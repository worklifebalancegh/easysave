<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Payout reservation requires MySQL/MariaDB.');
        }

        // DDL is non-atomic. Stop all writers; see MERGE-NOTES.md.
        $required = [
            'spr_before_update', 'trg_journal_seal_validate_insert', 'trg_ledger_transactions_no_update',
            'trg_ledger_transactions_no_delete', 'trg_gl_sealed_insert', 'trg_customer_gl_sealed_insert',
            'trg_attribution_sealed_insert', 'trg_journal_seal_no_update', 'trg_journal_seal_no_delete',
            'trg_ledger_entries_no_update', 'trg_ledger_entries_no_delete',
            'trg_customer_ledger_no_update', 'trg_customer_ledger_no_delete',
            'spp_prelaunch_insert', 'spp_prelaunch_update', 'spp_prelaunch_delete',
            'pd_prelaunch_insert', 'pd_prelaunch_update', 'pd_prelaunch_delete',
        ];
        $installed = DB::table('information_schema.TRIGGERS')
            ->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())
            ->pluck('TRIGGER_NAME')->all();
        if (array_diff($required, $installed)
            || array_intersect(['trg_ledger_type_insert', 'spp_reservation_validate_insert'], $installed)) {
            throw new RuntimeException('Expected R.5A and ledger triggers not installed, or partial reservation migration detected.');
        }
        $status = DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TRIGGER_NAME', 'spr_before_update')->value('ACTION_STATEMENT');
        if (!str_contains((string) $status, 'Reopened payout must clear authorization')) {
            throw new RuntimeException('R.3 payout update trigger is not installed.');
        }
        if (!DB::table('financial_operation_locks')->where('name', 'payout_integrity')->exists()
            || DB::table('ledger_transactions')->where('transaction_type', '!=', 'contribution')->exists()
            || DB::table('ledger_transactions')->whereNull('payment_id')->exists()
            || DB::table('savings_payout_postings')->exists() || DB::table('payout_disbursements')->exists()) {
            throw new RuntimeException('Reservation migration expects the R.5B lock and contribution-only ledger with empty payout financial tables.');
        }

        $liability = DB::table('ledger_accounts')->where('code', '2001')->first();
        $payable = DB::table('ledger_accounts')->where('code', '2003')->first();
        if (!$liability || $liability->type !== 'liability' || $liability->currency !== 'GHS'
            || ($payable && ($payable->type !== 'liability' || $payable->currency !== 'GHS'))) {
            throw new RuntimeException('Invalid savings or withdrawals payable GL account.');
        }
        if (!$payable) {
            DB::table('ledger_accounts')->insert([
                'code' => '2003', 'name' => 'Withdrawals Payable', 'type' => 'liability',
                'currency' => 'GHS', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Keep existing unique payment index and foreign-key relationship.
        DB::statement('ALTER TABLE ledger_transactions DROP FOREIGN KEY ledger_transactions_payment_id_foreign, MODIFY payment_id BIGINT UNSIGNED NULL, ADD CONSTRAINT ledger_transactions_payment_nullable_fk FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT');

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ledger_type_insert
BEFORE INSERT ON ledger_transactions
FOR EACH ROW
BEGIN
    DECLARE matching_payouts INT DEFAULT 0;
    IF NEW.transaction_type = 'contribution' THEN
        IF NEW.payment_id IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Contribution payment is required';
        END IF;
    ELSEIF NEW.transaction_type = 'payout_reservation' THEN
        IF NEW.payment_id IS NOT NULL OR NEW.reversal_of_id IS NOT NULL OR NEW.posted_by IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid payout reservation identity';
        END IF;

        SELECT COUNT(*) INTO matching_payouts FROM savings_payout_requests p
        WHERE BINARY NEW.event_key = BINARY CONCAT('savings-payout:', p.id, ':reservation')
            AND p.status = 'authorized' AND p.active_slot = 1
            AND p.type = 'maturity' AND p.currency = 'GHS'
            AND p.net_amount > 0 AND p.net_amount = p.gross_amount AND p.deduction_amount = 0
            AND p.admin_authorized_at IS NOT NULL AND p.reviewed_at IS NOT NULL
            AND p.assigned_to = p.reviewed_by AND p.reviewed_by <> p.authorized_by
            AND NEW.posted_by NOT IN (p.user_id, p.assigned_to, p.reviewed_by, p.authorized_by)
        FOR UPDATE;

        IF matching_payouts <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Authorized payout and independent processor required';
        END IF;
    ELSE
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Journal type is not released';
    END IF;
END
SQL);
        DB::unprepared('DROP TRIGGER trg_journal_seal_validate_insert');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_journal_seal_validate_insert
BEFORE INSERT ON ledger_journal_seals
FOR EACH ROW
BEGIN

    DECLARE journal_id BIGINT UNSIGNED;
    DECLARE journal_type VARCHAR(40);
    DECLARE reservation_count INT DEFAULT 0;
    DECLARE line_count INT DEFAULT 0;
    DECLARE customer_count INT DEFAULT 0;
    DECLARE attribution_count INT DEFAULT 0;
    DECLARE invalid_count INT DEFAULT 0;

    DECLARE debit_total DECIMAL(24,2);
    DECLARE credit_total DECIMAL(24,2);

    SELECT id, transaction_type INTO journal_id, journal_type
    FROM ledger_transactions
    WHERE id = NEW.ledger_transaction_id
    FOR UPDATE;

    SELECT
        COUNT(*),
        COALESCE(SUM(
            CASE WHEN side = 'debit'
                THEN amount ELSE 0 END
        ), 0),
        COALESCE(SUM(
            CASE WHEN side = 'credit'
                THEN amount ELSE 0 END
        ), 0),
        COALESCE(SUM(
            CASE WHEN side NOT IN ('debit', 'credit')
                OR amount <= 0
                THEN 1 ELSE 0 END
        ), 0)

    INTO
        line_count,
        debit_total,
        credit_total,
        invalid_count

    FROM ledger_entries
    WHERE ledger_transaction_id =
        NEW.ledger_transaction_id
    FOR UPDATE;

    SELECT COUNT(*) INTO customer_count
    FROM customer_ledger_entries
    WHERE ledger_transaction_id =
        NEW.ledger_transaction_id
    FOR UPDATE;

    SELECT COUNT(*) INTO attribution_count
    FROM contribution_account_attributions
    WHERE ledger_transaction_id =
        NEW.ledger_transaction_id
    FOR UPDATE;

    IF line_count <> 2
        OR customer_count <> 1
        OR invalid_count > 0
        OR debit_total <= 0
        OR debit_total <> credit_total
        OR NEW.total_debits <> debit_total
        OR NEW.total_credits <> credit_total
        OR NEW.entry_count <> line_count
        OR NEW.customer_entry_count <> customer_count

    THEN

        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Journal does not satisfy sealing requirements';

    END IF;

    IF journal_type = 'contribution' THEN
        IF NEW.hash_version <> 1 OR attribution_count <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid contribution seal version or attribution';
        END IF;
    ELSEIF journal_type = 'payout_reservation' THEN
        IF NEW.hash_version <> 2 OR attribution_count <> 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid reservation seal version or attribution';
        END IF;

        SELECT COUNT(*) INTO reservation_count
        FROM ledger_transactions j
        JOIN savings_payout_requests p ON BINARY j.event_key = BINARY CONCAT('savings-payout:', p.id, ':reservation')
        JOIN ledger_entries d ON d.ledger_transaction_id = j.id AND d.side = 'debit'
        JOIN ledger_accounts da ON da.id = d.ledger_account_id
        JOIN ledger_entries c ON c.ledger_transaction_id = j.id AND c.side = 'credit'
        JOIN ledger_accounts ca ON ca.id = c.ledger_account_id
        JOIN customer_ledger_entries ce ON ce.ledger_transaction_id = j.id AND ce.ledger_entry_id = d.id
        JOIN savings_payout_reviews rr ON rr.savings_payout_request_id = p.id AND rr.review_round = p.review_round AND rr.decision = 'recommend_approval'
        JOIN savings_payout_reviews ar ON ar.savings_payout_request_id = p.id AND ar.review_round = p.review_round AND ar.decision = 'authorize'
        WHERE j.id = NEW.ledger_transaction_id
            AND j.payment_id IS NULL AND j.reversal_of_id IS NULL
            AND p.status = 'authorized' AND p.active_slot = 1 AND p.type = 'maturity'
            AND p.currency = 'GHS' AND p.net_amount > 0 AND p.gross_amount = p.net_amount AND p.deduction_amount = 0
            AND p.assigned_to = p.reviewed_by AND p.reviewed_by <> p.authorized_by
            AND j.posted_by NOT IN (p.user_id, p.assigned_to, p.reviewed_by, p.authorized_by)
            AND NEW.sealed_by = j.posted_by
            AND rr.officer_id = p.reviewed_by AND ar.officer_id = p.authorized_by
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata, '$.payout_id')) = CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata, '$.review_round')) = CAST(p.review_round AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata, '$.integrity_version')) = '1'
            AND JSON_UNQUOTE(JSON_EXTRACT(rr.assessment_snapshot, '$.integrity_version')) = '1'
            AND JSON_UNQUOTE(JSON_EXTRACT(ar.assessment_snapshot, '$.integrity_version')) = '1'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata, '$.integrity_fingerprint')) REGEXP '^[0-9a-f]{64}$'
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(j.metadata, '$.integrity_fingerprint')) = BINARY JSON_UNQUOTE(JSON_EXTRACT(rr.assessment_snapshot, '$.integrity_fingerprint'))
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(j.metadata, '$.integrity_fingerprint')) = BINARY JSON_UNQUOTE(JSON_EXTRACT(ar.assessment_snapshot, '$.integrity_fingerprint'))
            AND da.code = '2001' AND da.type = 'liability' AND da.currency = 'GHS'
            AND ca.code = '2003' AND ca.type = 'liability' AND ca.currency = 'GHS'
            AND d.amount = p.net_amount AND c.amount = p.net_amount
            AND ce.user_id = p.user_id AND ce.savings_challenge_id = p.savings_challenge_id
            AND ce.entry_type = 'payout_reservation' AND ce.side = 'debit'
            AND ce.amount = p.net_amount AND ce.posted_at = j.posted_at
        FOR UPDATE;

        IF reservation_count <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid reservation journal or authorization evidence';
        END IF;
    ELSE
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unsupported journal type';
    END IF;
END
SQL);
        DB::unprepared(<<<'SQL'
CREATE TRIGGER spp_reservation_validate_insert
BEFORE INSERT ON savings_payout_postings
FOR EACH ROW
BEGIN
    DECLARE matching_reservations INT DEFAULT 0;

    IF NEW.posting_type <> 'reservation' OR NEW.currency <> 'GHS' OR NEW.amount <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only GHS reservation posting is released';
    END IF;

    SELECT COUNT(*) INTO matching_reservations
    FROM savings_payout_requests p
    JOIN ledger_transactions j ON j.id = NEW.ledger_transaction_id
    JOIN ledger_journal_seals ls ON ls.ledger_transaction_id = j.id
    WHERE p.id = NEW.savings_payout_request_id AND p.status = 'authorized' AND p.active_slot = 1
        AND p.currency = NEW.currency AND p.net_amount = NEW.amount AND p.gross_amount = NEW.amount AND p.deduction_amount = 0
        AND BINARY j.event_key = BINARY CONCAT('savings-payout:', p.id, ':reservation')
        AND j.payment_id IS NULL AND j.transaction_type = 'payout_reservation'
        AND j.posted_by = NEW.posted_by AND j.posted_at = NEW.posted_at
        AND NEW.posted_by NOT IN (p.user_id, p.assigned_to, p.reviewed_by, p.authorized_by)
        AND ls.hash_version = 2 AND ls.sealed_by = NEW.posted_by AND ls.entry_count = 2 AND ls.customer_entry_count = 1
        AND ls.total_debits = NEW.amount AND ls.total_credits = NEW.amount
    FOR UPDATE;

    IF matching_reservations <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A sealed matching reservation journal is required';
    END IF;
END
SQL);
        DB::unprepared('DROP TRIGGER spr_before_update');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER spr_before_update
BEFORE UPDATE ON savings_payout_requests
FOR EACH ROW
BEGIN
    /*
    |--------------------------------------------------------------------------
    | Immutable identity, linkage, snapshot, and financial amount checks
    |--------------------------------------------------------------------------
    */
    IF NOT (OLD.reference <=> NEW.reference)
        OR NOT (OLD.request_token <=> NEW.request_token)
        OR NOT (OLD.user_id <=> NEW.user_id)
        OR NOT (OLD.savings_challenge_id <=> NEW.savings_challenge_id)
        OR NOT (OLD.customer_payout_account_id <=> NEW.customer_payout_account_id)
        OR NOT (OLD.savings_challenge_maturity_id <=> NEW.savings_challenge_maturity_id)
        OR NOT (OLD.type <=> NEW.type)
        OR NOT (OLD.currency <=> NEW.currency)
        OR NOT (OLD.gross_amount <=> NEW.gross_amount)
        OR NOT (OLD.deduction_amount <=> NEW.deduction_amount)
        OR NOT (OLD.net_amount <=> NEW.net_amount)
        OR NOT (OLD.payout_account_snapshot <=> NEW.payout_account_snapshot)
        OR NOT (OLD.eligibility_snapshot <=> NEW.eligibility_snapshot)
        OR NOT (OLD.authorized_at <=> NEW.authorized_at)
        OR NOT (OLD.requested_at <=> NEW.requested_at)
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Payout request identity and amounts are immutable';
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Allowed status transitions
    |--------------------------------------------------------------------------
    */
    IF NOT (
        (OLD.status = 'requested'
            AND NEW.status IN (
                'under_review',
                'cancelled'
            ))

        OR

        (OLD.status = 'under_review'
            AND NEW.status IN (
                'reviewed',
                'rejected',
                'exception'
            ))

        OR

        (OLD.status = 'reviewed'
            AND NEW.status IN (
                'authorized',
                'rejected',
                'exception'
            ))

        OR

        (OLD.status = 'authorized' AND NEW.status IN ('exception', 'approved'))

        OR

        (OLD.status = 'exception'
            AND NEW.status IN (
                'under_review',
                'rejected'
            ))
    )
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Invalid payout review transition';
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Active slot gating
    |--------------------------------------------------------------------------
    */
    IF (OLD.status = 'authorized' AND NEW.status = 'exception')
        OR (OLD.status = 'exception' AND NEW.status IN ('under_review','rejected'))
    THEN
        IF EXISTS (SELECT 1 FROM savings_payout_postings WHERE savings_payout_request_id = OLD.id)
            OR EXISTS (SELECT 1 FROM payout_disbursements WHERE savings_payout_request_id = OLD.id)
        THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Financial activity blocks administrative transition';
        END IF;
    END IF;

    IF NEW.status = 'approved' THEN
        IF NOT EXISTS (
            SELECT 1 FROM savings_payout_postings sp
            JOIN ledger_transactions j ON j.id = sp.ledger_transaction_id
            JOIN ledger_journal_seals ls ON ls.ledger_transaction_id = j.id
            WHERE sp.savings_payout_request_id = OLD.id
                AND sp.posting_type = 'reservation' AND sp.currency = OLD.currency
                AND sp.amount = OLD.net_amount AND sp.posted_by = j.posted_by
                AND sp.posted_at = j.posted_at
                AND BINARY j.event_key = BINARY CONCAT('savings-payout:', OLD.id, ':reservation')
                AND j.transaction_type = 'payout_reservation' AND j.payment_id IS NULL
                AND ls.hash_version = 2 AND ls.sealed_by = sp.posted_by
                AND ls.total_debits = OLD.net_amount AND ls.total_credits = OLD.net_amount
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A sealed reservation posting is required';
        END IF;
    END IF;

    IF NEW.status IN ('cancelled', 'rejected')
    THEN
        IF NEW.active_slot IS NOT NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Terminal request must release active slot';
        END IF;
    ELSE
        IF NOT (NEW.active_slot <=> 1)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Blocking payout must retain active slot';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Review assignment & round immutability
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'under_review'
    THEN
        IF NEW.assigned_to IS NULL
            OR NEW.assigned_at IS NULL
            OR NEW.assigned_to = NEW.user_id
            OR NEW.review_round <> OLD.review_round + 1
            OR NEW.reviewed_by IS NOT NULL
            OR NEW.reviewed_at IS NOT NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid payout review assignment';
        END IF;
    ELSE
        IF NOT (OLD.assigned_to <=> NEW.assigned_to)
            OR NOT (OLD.assigned_at <=> NEW.assigned_at)
            OR OLD.review_round <> NEW.review_round
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Review assignment cannot be changed';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Review evidence & maker-checker checks
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'reviewed'
    THEN
        IF NEW.reviewed_by IS NULL
            OR NEW.reviewed_at IS NULL
            OR NOT (NEW.reviewed_by <=> NEW.assigned_to)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Assigned officer must complete review';
        END IF;
    ELSEIF NEW.status <> 'under_review'
    THEN
        IF NOT (OLD.reviewed_by <=> NEW.reviewed_by)
            OR NOT (OLD.reviewed_at <=> NEW.reviewed_at)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Existing review evidence cannot be changed';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Authorization evidence & independence
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'authorized'
    THEN
        IF NEW.authorized_by IS NULL
            OR NEW.admin_authorized_at IS NULL
            OR NEW.reviewed_by IS NULL
            OR NEW.authorized_by = NEW.reviewed_by
            OR NEW.authorized_by = NEW.assigned_to
            OR NEW.authorized_by = NEW.user_id
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent payout authorization required';
        END IF;
    ELSEIF OLD.status = 'exception' AND NEW.status = 'under_review'
    THEN
        IF NEW.authorized_by IS NOT NULL OR NEW.admin_authorized_at IS NOT NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reopened payout must clear authorization';
        END IF;
    ELSE
        IF NOT (OLD.authorized_by <=> NEW.authorized_by)
            OR NOT (
                OLD.admin_authorized_at
                <=> NEW.admin_authorized_at
            )
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid authorization field modification';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Rejection evidence & independence
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'rejected'
    THEN
        IF NEW.rejected_by IS NULL
            OR NEW.rejected_at IS NULL
            OR NEW.rejection_reason IS NULL
            OR NEW.rejected_by = NEW.user_id
            OR NEW.rejected_by = NEW.assigned_to
            OR NEW.rejected_by = NEW.reviewed_by
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent rejection evidence required';
        END IF;
    ELSE
        IF NOT (OLD.rejected_by <=> NEW.rejected_by)
            OR NOT (OLD.rejected_at <=> NEW.rejected_at)
            OR NOT (
                OLD.rejection_reason
                <=> NEW.rejection_reason
            )
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid rejection field modification';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Cancellation timestamp gating
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'cancelled'
    THEN
        IF NEW.cancelled_at IS NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Cancellation timestamp required';
        END IF;
    ELSE
        IF NOT (OLD.cancelled_at <=> NEW.cancelled_at)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid cancellation timestamp';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Exception & settlement guards
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'exception'
        AND NEW.exception_code IS NULL
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Exception category required';
    END IF;

    IF NEW.settled_at IS NOT NULL
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Settlement is not yet supported';
    END IF;
END
SQL);
        // Release only reservation inserts; all update/delete and disbursement guards stay installed.
        DB::unprepared('DROP TRIGGER spp_prelaunch_insert');
    }

    public function down(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Payout reservation requires MySQL/MariaDB.');
        }
        if (DB::table('ledger_transactions')->whereNull('payment_id')->exists()
            || DB::table('ledger_transactions')->where('transaction_type', '!=', 'contribution')->exists()
            || DB::table('savings_payout_postings')->exists()
            || DB::table('payout_disbursements')->exists()
            || DB::table('savings_payout_requests')->whereIn('status', ['approved','processing','settled'])->exists()) {
            throw new RuntimeException('Cannot roll back after financial posting. Disable feature and use a forward correction.');
        }
        DB::unprepared("CREATE TRIGGER spp_prelaunch_insert BEFORE INSERT ON savings_payout_postings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payout financial operations are not released'");
        DB::unprepared('DROP TRIGGER spp_reservation_validate_insert');
        DB::unprepared('DROP TRIGGER spr_before_update');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER spr_before_update
BEFORE UPDATE ON savings_payout_requests
FOR EACH ROW
BEGIN
    /*
    |--------------------------------------------------------------------------
    | Immutable identity, linkage, snapshot, and financial amount checks
    |--------------------------------------------------------------------------
    */
    IF NOT (OLD.reference <=> NEW.reference)
        OR NOT (OLD.request_token <=> NEW.request_token)
        OR NOT (OLD.user_id <=> NEW.user_id)
        OR NOT (OLD.savings_challenge_id <=> NEW.savings_challenge_id)
        OR NOT (OLD.customer_payout_account_id <=> NEW.customer_payout_account_id)
        OR NOT (OLD.savings_challenge_maturity_id <=> NEW.savings_challenge_maturity_id)
        OR NOT (OLD.type <=> NEW.type)
        OR NOT (OLD.currency <=> NEW.currency)
        OR NOT (OLD.gross_amount <=> NEW.gross_amount)
        OR NOT (OLD.deduction_amount <=> NEW.deduction_amount)
        OR NOT (OLD.net_amount <=> NEW.net_amount)
        OR NOT (OLD.payout_account_snapshot <=> NEW.payout_account_snapshot)
        OR NOT (OLD.eligibility_snapshot <=> NEW.eligibility_snapshot)
        OR NOT (OLD.authorized_at <=> NEW.authorized_at)
        OR NOT (OLD.requested_at <=> NEW.requested_at)
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Payout request identity and amounts are immutable';
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Allowed status transitions
    |--------------------------------------------------------------------------
    */
    IF NOT (
        (OLD.status = 'requested'
            AND NEW.status IN (
                'under_review',
                'cancelled'
            ))

        OR

        (OLD.status = 'under_review'
            AND NEW.status IN (
                'reviewed',
                'rejected',
                'exception'
            ))

        OR

        (OLD.status = 'reviewed'
            AND NEW.status IN (
                'authorized',
                'rejected',
                'exception'
            ))

        OR

        (OLD.status = 'authorized' AND NEW.status = 'exception')

        OR

        (OLD.status = 'exception'
            AND NEW.status IN (
                'under_review',
                'rejected'
            ))
    )
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Invalid payout review transition';
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Active slot gating
    |--------------------------------------------------------------------------
    */
    IF (OLD.status = 'authorized' AND NEW.status = 'exception')
        OR (OLD.status = 'exception' AND NEW.status IN ('under_review','rejected'))
    THEN
        IF EXISTS (SELECT 1 FROM savings_payout_postings WHERE savings_payout_request_id = OLD.id)
            OR EXISTS (SELECT 1 FROM payout_disbursements WHERE savings_payout_request_id = OLD.id)
        THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Financial activity blocks administrative transition';
        END IF;
    END IF;

    IF NEW.status IN ('cancelled', 'rejected')
    THEN
        IF NEW.active_slot IS NOT NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Terminal request must release active slot';
        END IF;
    ELSE
        IF NOT (NEW.active_slot <=> 1)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Blocking payout must retain active slot';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Review assignment & round immutability
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'under_review'
    THEN
        IF NEW.assigned_to IS NULL
            OR NEW.assigned_at IS NULL
            OR NEW.assigned_to = NEW.user_id
            OR NEW.review_round <> OLD.review_round + 1
            OR NEW.reviewed_by IS NOT NULL
            OR NEW.reviewed_at IS NOT NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid payout review assignment';
        END IF;
    ELSE
        IF NOT (OLD.assigned_to <=> NEW.assigned_to)
            OR NOT (OLD.assigned_at <=> NEW.assigned_at)
            OR OLD.review_round <> NEW.review_round
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Review assignment cannot be changed';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Review evidence & maker-checker checks
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'reviewed'
    THEN
        IF NEW.reviewed_by IS NULL
            OR NEW.reviewed_at IS NULL
            OR NOT (NEW.reviewed_by <=> NEW.assigned_to)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Assigned officer must complete review';
        END IF;
    ELSEIF NEW.status <> 'under_review'
    THEN
        IF NOT (OLD.reviewed_by <=> NEW.reviewed_by)
            OR NOT (OLD.reviewed_at <=> NEW.reviewed_at)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Existing review evidence cannot be changed';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Authorization evidence & independence
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'authorized'
    THEN
        IF NEW.authorized_by IS NULL
            OR NEW.admin_authorized_at IS NULL
            OR NEW.reviewed_by IS NULL
            OR NEW.authorized_by = NEW.reviewed_by
            OR NEW.authorized_by = NEW.assigned_to
            OR NEW.authorized_by = NEW.user_id
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent payout authorization required';
        END IF;
    ELSEIF OLD.status = 'exception' AND NEW.status = 'under_review'
    THEN
        IF NEW.authorized_by IS NOT NULL OR NEW.admin_authorized_at IS NOT NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reopened payout must clear authorization';
        END IF;
    ELSE
        IF NOT (OLD.authorized_by <=> NEW.authorized_by)
            OR NOT (
                OLD.admin_authorized_at
                <=> NEW.admin_authorized_at
            )
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid authorization field modification';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Rejection evidence & independence
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'rejected'
    THEN
        IF NEW.rejected_by IS NULL
            OR NEW.rejected_at IS NULL
            OR NEW.rejection_reason IS NULL
            OR NEW.rejected_by = NEW.user_id
            OR NEW.rejected_by = NEW.assigned_to
            OR NEW.rejected_by = NEW.reviewed_by
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent rejection evidence required';
        END IF;
    ELSE
        IF NOT (OLD.rejected_by <=> NEW.rejected_by)
            OR NOT (OLD.rejected_at <=> NEW.rejected_at)
            OR NOT (
                OLD.rejection_reason
                <=> NEW.rejection_reason
            )
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid rejection field modification';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Cancellation timestamp gating
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'cancelled'
    THEN
        IF NEW.cancelled_at IS NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Cancellation timestamp required';
        END IF;
    ELSE
        IF NOT (OLD.cancelled_at <=> NEW.cancelled_at)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid cancellation timestamp';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Exception & settlement guards
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'exception'
        AND NEW.exception_code IS NULL
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Exception category required';
    END IF;

    IF NEW.settled_at IS NOT NULL
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Settlement is not yet supported';
    END IF;
END
SQL);
        DB::unprepared('DROP TRIGGER trg_journal_seal_validate_insert');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_journal_seal_validate_insert
BEFORE INSERT ON ledger_journal_seals
FOR EACH ROW
BEGIN

    DECLARE journal_id BIGINT UNSIGNED;
    DECLARE line_count INT DEFAULT 0;
    DECLARE customer_count INT DEFAULT 0;
    DECLARE attribution_count INT DEFAULT 0;
    DECLARE invalid_count INT DEFAULT 0;

    DECLARE debit_total DECIMAL(24,2);
    DECLARE credit_total DECIMAL(24,2);

    SELECT id INTO journal_id
    FROM ledger_transactions
    WHERE id = NEW.ledger_transaction_id
    FOR UPDATE;

    SELECT
        COUNT(*),
        COALESCE(SUM(
            CASE WHEN side = 'debit'
                THEN amount ELSE 0 END
        ), 0),
        COALESCE(SUM(
            CASE WHEN side = 'credit'
                THEN amount ELSE 0 END
        ), 0),
        COALESCE(SUM(
            CASE WHEN side NOT IN ('debit', 'credit')
                OR amount <= 0
                THEN 1 ELSE 0 END
        ), 0)

    INTO
        line_count,
        debit_total,
        credit_total,
        invalid_count

    FROM ledger_entries
    WHERE ledger_transaction_id =
        NEW.ledger_transaction_id
    FOR UPDATE;

    SELECT COUNT(*) INTO customer_count
    FROM customer_ledger_entries
    WHERE ledger_transaction_id =
        NEW.ledger_transaction_id
    FOR UPDATE;

    SELECT COUNT(*) INTO attribution_count
    FROM contribution_account_attributions
    WHERE ledger_transaction_id =
        NEW.ledger_transaction_id
    FOR UPDATE;

    IF line_count <> 2
        OR customer_count <> 1
        OR attribution_count <> 1
        OR invalid_count > 0
        OR debit_total <= 0
        OR debit_total <> credit_total
        OR NEW.total_debits <> debit_total
        OR NEW.total_credits <> credit_total
        OR NEW.entry_count <> line_count
        OR NEW.customer_entry_count <> customer_count

    THEN

        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Journal does not satisfy sealing requirements';

    END IF;

END
SQL);
        DB::unprepared('DROP TRIGGER trg_ledger_type_insert');
        DB::statement('ALTER TABLE ledger_transactions DROP FOREIGN KEY ledger_transactions_payment_nullable_fk, MODIFY payment_id BIGINT UNSIGNED NOT NULL, ADD CONSTRAINT ledger_transactions_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT');
        // Keep account 2003, which is harmless and might have been provisioned before this migration.
    }
};
