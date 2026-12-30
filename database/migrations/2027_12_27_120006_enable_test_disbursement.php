<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql','mariadb'], true)) {
            throw new RuntimeException('Disbursement requires MySQL/MariaDB.');
        }
        $names = DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())->pluck('TRIGGER_NAME')->all();
        $required = ['pd_prelaunch_insert','pd_prelaunch_update','pd_prelaunch_delete','spr_before_update','spp_reservation_validate_insert','spp_prelaunch_update','spp_prelaunch_delete','trg_ledger_type_insert','trg_journal_seal_validate_insert'];
        $status = DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())->where('TRIGGER_NAME','spr_before_update')->value('ACTION_STATEMENT');
        if (array_diff($required,$names) || array_intersect(['pd_disbursement_insert','pd_disbursement_update'],$names)
            || !str_contains((string) $status,'A sealed reservation posting is required')
            || DB::table('payout_disbursements')->exists()
            || DB::table('savings_payout_requests')->whereIn('status',['processing','settled'])->exists()) {
            throw new RuntimeException('Expected Phase 3D.4B triggers and unused disbursement table.');
        }
        DB::statement('ALTER TABLE payout_disbursements ADD UNIQUE INDEX pd_evidence_hash_unique (evidence_sha256)');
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
        OR (OLD.status = 'approved' AND NEW.status = 'processing')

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

    IF NEW.status = 'processing' THEN
        IF NOT EXISTS (
            SELECT 1 FROM payout_disbursements d
            JOIN savings_payout_postings sp ON sp.savings_payout_request_id = OLD.id AND sp.posting_type = 'reservation'
            JOIN ledger_journal_seals ls ON ls.ledger_transaction_id = sp.ledger_transaction_id
            WHERE d.savings_payout_request_id = OLD.id AND d.status = 'prepared' AND d.active_slot = 1
                AND d.amount = OLD.net_amount AND d.currency = OLD.currency
                AND sp.amount = d.amount AND sp.currency = d.currency AND ls.hash_version = 2
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A prepared disbursement and sealed reservation are required';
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
        DB::unprepared(<<<'SQL'
CREATE TRIGGER pd_disbursement_insert
BEFORE INSERT ON payout_disbursements
FOR EACH ROW
BEGIN
    DECLARE matching INT DEFAULT 0;
    IF NEW.status <> 'prepared' OR NOT (NEW.active_slot <=> 1)
        OR NEW.prepared_at IS NULL OR NEW.amount <= 0
        OR NEW.external_reference IS NOT NULL OR NEW.evidence_path IS NOT NULL OR NEW.evidence_sha256 IS NOT NULL
        OR NEW.recorded_by IS NOT NULL OR NEW.recorded_at IS NOT NULL OR NEW.transferred_at IS NOT NULL
        OR NEW.verified_by IS NOT NULL OR NEW.verified_at IS NOT NULL OR NEW.verification_notes IS NOT NULL OR NEW.settled_at IS NOT NULL
        OR NEW.exception_code IS NOT NULL OR NEW.exception_reason IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'New instruction must be prepared without transfer evidence';
    END IF;
    SELECT COUNT(*) INTO matching
    FROM savings_payout_requests p
    JOIN savings_payout_postings sp ON sp.savings_payout_request_id = p.id AND sp.posting_type = 'reservation'
    JOIN ledger_transactions j ON j.id = sp.ledger_transaction_id
    JOIN ledger_journal_seals ls ON ls.ledger_transaction_id = j.id
    JOIN external_financial_accounts ea ON ea.id = NEW.source_account_id
    JOIN ledger_accounts gl ON gl.id = ea.ledger_account_id
    JOIN customer_payout_accounts ca ON ca.id = p.customer_payout_account_id
    WHERE p.id = NEW.savings_payout_request_id AND p.status = 'approved' AND p.active_slot = 1
        AND NEW.amount = p.net_amount AND NEW.currency = 'GHS' AND NEW.currency = p.currency
        AND sp.amount = NEW.amount AND sp.currency = NEW.currency
        AND j.transaction_type = 'payout_reservation' AND ls.hash_version = 2
        AND BINARY j.event_key = BINARY CONCAT('savings-payout:',p.id,':reservation')
        AND ls.total_debits = NEW.amount AND ls.total_credits = NEW.amount
        AND NEW.prepared_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by)
        AND ea.status = 'active' AND ea.verified_at IS NOT NULL AND ea.verified_by IS NOT NULL
        AND ea.created_by <> ea.verified_by AND ea.currency = 'GHS'
        AND NEW.source_ledger_account_id = ea.ledger_account_id AND gl.type = 'asset' AND gl.currency = 'GHS'
        AND ca.user_id = p.user_id AND ca.status = 'verified' AND ca.verified_at IS NOT NULL
        AND ca.verified_by IS NOT NULL AND ca.deactivated_at IS NULL AND ca.currency = 'GHS'
        AND ca.account_type = ea.account_type
        AND ((ca.account_type = 'bank' AND NEW.method = 'bank_transfer')
            OR (ca.account_type = 'mobile_money' AND NEW.method = 'mobile_money'))
    FOR UPDATE;
    IF matching <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid reservation, source, destination or processor';
    END IF;
END
SQL);
        DB::unprepared(<<<'SQL'
CREATE TRIGGER pd_disbursement_update
BEFORE UPDATE ON payout_disbursements
FOR EACH ROW
BEGIN
    IF NOT (OLD.reference <=> NEW.reference)
        OR NOT (OLD.savings_payout_request_id <=> NEW.savings_payout_request_id)
        OR NOT (OLD.source_account_id <=> NEW.source_account_id)
        OR NOT (OLD.source_ledger_account_id <=> NEW.source_ledger_account_id)
        OR NOT (BINARY OLD.source_account_snapshot <=> BINARY NEW.source_account_snapshot)
        OR NOT (BINARY OLD.destination_account_snapshot <=> BINARY NEW.destination_account_snapshot)
        OR NOT (OLD.amount <=> NEW.amount) OR NOT (OLD.currency <=> NEW.currency) OR NOT (OLD.method <=> NEW.method)
        OR NOT (OLD.prepared_at <=> NEW.prepared_at) OR NOT (OLD.prepared_by <=> NEW.prepared_by)
        OR NOT (OLD.created_at <=> NEW.created_at) OR NOT (NEW.active_slot <=> 1)
        OR NEW.verified_by IS NOT NULL OR NEW.verified_at IS NOT NULL OR NEW.verification_notes IS NOT NULL OR NEW.settled_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Instruction identity immutable; settlement not released';
    END IF;
    IF NOT ((OLD.status = 'prepared' AND NEW.status IN ('in_progress','uncertain'))
        OR (OLD.status = 'in_progress' AND NEW.status IN ('transfer_recorded','uncertain'))
        OR (OLD.status = 'transfer_recorded' AND NEW.status = 'uncertain')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Instruction transition is not released';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM savings_payout_requests p WHERE p.id = OLD.savings_payout_request_id
        AND p.status = 'processing' AND p.active_slot = 1 AND p.net_amount = OLD.amount AND p.currency = OLD.currency) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Instruction requires a processing payout';
    END IF;
    IF OLD.recorded_at IS NOT NULL THEN
        IF NOT (BINARY OLD.external_reference <=> BINARY NEW.external_reference)
            OR NOT (BINARY OLD.evidence_path <=> BINARY NEW.evidence_path)
            OR NOT (BINARY OLD.evidence_sha256 <=> BINARY NEW.evidence_sha256)
            OR NOT (OLD.recorded_by <=> NEW.recorded_by) OR NOT (OLD.recorded_at <=> NEW.recorded_at)
            OR NOT (OLD.transferred_at <=> NEW.transferred_at) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Recorded evidence cannot change';
        END IF;
    ELSEIF NEW.status = 'transfer_recorded' THEN
        IF NEW.recorded_by IS NULL OR NEW.recorded_by <> OLD.prepared_by OR NEW.recorded_at IS NULL
            OR NEW.transferred_at IS NULL OR NEW.transferred_at < OLD.prepared_at OR NEW.transferred_at > NEW.recorded_at
            OR NEW.external_reference IS NULL OR NEW.external_reference NOT REGEXP '^[A-Z0-9][A-Z0-9._/-]{2,190}$'
            OR NEW.evidence_path IS NULL OR NEW.evidence_path NOT LIKE CONCAT('payout-evidence/',OLD.reference,'/%')
            OR NEW.evidence_sha256 IS NULL OR NEW.evidence_sha256 NOT REGEXP '^[0-9a-f]{64}$' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Complete transfer evidence required';
        END IF;
    ELSEIF NEW.recorded_by IS NOT NULL OR NEW.recorded_at IS NOT NULL OR NEW.transferred_at IS NOT NULL
        OR NEW.external_reference IS NOT NULL OR NEW.evidence_path IS NOT NULL OR NEW.evidence_sha256 IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transfer evidence cannot be added at this stage';
    END IF;
    IF NEW.status = 'uncertain' THEN
        IF NEW.exception_code <> 'transfer_outcome_uncertain' OR NEW.exception_code IS NULL
            OR NEW.exception_reason IS NULL OR CHAR_LENGTH(TRIM(NEW.exception_reason)) < 10 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hold reason required';
        END IF;
    ELSEIF NEW.exception_code IS NOT NULL OR NEW.exception_reason IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected exception fields';
    END IF;
END
SQL);
        DB::unprepared('DROP TRIGGER pd_prelaunch_insert');
        DB::unprepared('DROP TRIGGER pd_prelaunch_update');
    }

    public function down(): void
    {
        if (DB::table('payout_disbursements')->exists() || DB::table('savings_payout_requests')->whereIn('status',['processing','settled'])->exists()) {
            throw new RuntimeException('Disbursement history exists; rollback forbidden.');
        }
        foreach (['INSERT','UPDATE'] as $event) {
            $name = 'pd_prelaunch_'.strtolower($event);
            DB::unprepared("CREATE TRIGGER `$name` BEFORE $event ON payout_disbursements FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payout financial operations are not released'");
        }
        DB::unprepared('DROP TRIGGER pd_disbursement_insert');
        DB::unprepared('DROP TRIGGER pd_disbursement_update');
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
        DB::statement('ALTER TABLE payout_disbursements DROP INDEX pd_evidence_hash_unique');
    }
};
