<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(),['mysql','mariadb'],true)) throw new RuntimeException('MySQL/MariaDB required.');
        $triggers=DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',DB::connection()->getDatabaseName())->pluck('ACTION_STATEMENT','TRIGGER_NAME')->all();
        $required=['trg_ledger_type_insert','trg_journal_seal_validate_insert','spp_reservation_validate_insert','pd_disbursement_update','spr_before_update',
            'pd_disbursement_insert','pd_prelaunch_delete','spp_prelaunch_update','spp_prelaunch_delete','trg_gl_sealed_insert','trg_customer_gl_sealed_insert','trg_journal_seal_no_update','trg_journal_seal_no_delete'];
        if (array_diff($required,array_keys($triggers))
            || !str_contains((string)($triggers['spr_before_update']??''),'Settled instruction and sealed posting required')
            || !str_contains((string)($triggers['pd_disbursement_update']??''),'Independent verification and sealed settlement posting required')
            || DB::table('ledger_transactions')->where('transaction_type','payout_reservation_reversal')->exists()
            || DB::table('savings_payout_postings')->where('posting_type','reservation_reversal')->exists()
            || DB::table('savings_payout_requests')->where('status','failed')->exists()
            || DB::table('payout_disbursements')->whereIn('status',['failed','cancelled'])->exists()) {
            throw new RuntimeException('Expected Phase 3D.4C.2 schema without reversal history.');
        }
        DB::unprepared('DROP TRIGGER trg_ledger_type_insert');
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
    ELSEIF NEW.transaction_type = 'payout_settlement' THEN
        SELECT COUNT(*) INTO matching_payouts FROM savings_payout_requests p
        JOIN payout_disbursements pd ON pd.savings_payout_request_id = p.id AND pd.active_slot = 1
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id = p.id AND rp.posting_type = 'reservation'
        JOIN ledger_transactions rj ON rj.id = rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id = rj.id
        WHERE p.status = 'processing' AND p.active_slot = 1 AND p.type = 'maturity'
            AND p.currency = 'GHS' AND p.net_amount > 0 AND p.net_amount = p.gross_amount AND p.deduction_amount = 0
            AND pd.status = 'transfer_recorded' AND pd.currency = 'GHS' AND pd.amount = p.net_amount
            AND pd.recorded_by = pd.prepared_by AND pd.recorded_at IS NOT NULL AND pd.transferred_at IS NOT NULL
            AND pd.external_reference IS NOT NULL AND pd.evidence_path IS NOT NULL AND pd.evidence_sha256 REGEXP '^[0-9a-f]{64}$'
            AND rp.currency = 'GHS' AND rp.amount = p.net_amount
            AND rj.transaction_type = 'payout_reservation' AND rs.hash_version = 2
            AND rs.total_debits = rp.amount AND rs.total_credits = rp.amount
            AND BINARY NEW.event_key = BINARY CONCAT('savings-payout:',p.id,':settlement')
            AND NEW.payment_id IS NULL AND NEW.reversal_of_id IS NULL
            AND NEW.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by,pd.prepared_by,pd.recorded_by)
            AND NEW.posted_at >= pd.recorded_at
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.payout_id')) = CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.disbursement_id')) = CAST(pd.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.reservation_journal_id')) = CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.source_account_id')) = CAST(pd.source_account_id AS CHAR)
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.evidence_sha256')) = BINARY pd.evidence_sha256
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.simulation')) = 'true'
            AND NOT EXISTS (SELECT 1 FROM savings_payout_postings x WHERE x.savings_payout_request_id=p.id AND x.posting_type IN ('settlement','reservation_reversal'));
        IF matching_payouts <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Recorded disbursement and independent settlement officer required';
        END IF;
    ELSEIF NEW.transaction_type='payout_reservation_reversal' THEN
        SELECT COUNT(*) INTO matching_payouts FROM savings_payout_requests p
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id=p.id AND rp.posting_type='reservation'
        JOIN ledger_transactions rj ON rj.id=rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id=rj.id
        LEFT JOIN payout_disbursements pd ON pd.savings_payout_request_id=p.id
        WHERE p.status IN ('approved','processing') AND p.active_slot=1 AND p.type='maturity'
            AND p.currency='GHS' AND p.net_amount>0 AND p.net_amount=p.gross_amount AND p.deduction_amount=0 AND p.settled_at IS NULL
            AND rp.amount=p.net_amount AND rp.currency='GHS' AND rj.transaction_type='payout_reservation'
            AND rs.hash_version=2 AND rs.total_debits=rp.amount AND rs.total_credits=rp.amount
            AND BINARY NEW.event_key=BINARY CONCAT('savings-payout:',p.id,':reservation-reversal')
            AND NEW.payment_id IS NULL AND NEW.reversal_of_id=rj.id AND NEW.posted_at>=rj.posted_at
            AND NEW.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.payout_id'))=CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.reservation_journal_id'))=CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.simulation'))='true'
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.no_transfer_confirmed'))='true'
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.proof_reference')) REGEXP '^[A-Z0-9][A-Z0-9._/-]{2,190}$'
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.proof_sha256')) REGEXP '^[0-9a-f]{64}$'
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.proof_path')) LIKE CONCAT('payout-reversal-evidence/',p.id,'/%')
            AND CHAR_LENGTH(TRIM(JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.notes'))))>=20
            AND ((p.status='approved' AND pd.id IS NULL
                AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.proof_case'))='reserved_only'
                AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.disbursement_id')),'null')='null')
                OR (p.status='processing' AND pd.id IS NOT NULL AND pd.active_slot=1
                    AND pd.amount=p.net_amount AND pd.currency=p.currency
                    AND pd.recorded_by IS NULL AND pd.recorded_at IS NULL AND pd.transferred_at IS NULL
                    AND pd.external_reference IS NULL AND pd.evidence_path IS NULL AND pd.evidence_sha256 IS NULL
                    AND pd.verified_at IS NULL AND pd.verified_by IS NULL AND pd.settled_at IS NULL
                    AND NEW.posted_by<>pd.prepared_by
                    AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.disbursement_id'))=CAST(pd.id AS CHAR)
                    AND ((pd.status='prepared' AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.proof_case'))='prepared')
                        OR (pd.status='uncertain' AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.proof_case'))='held_no_recorded_transfer'))))
            AND NOT EXISTS (SELECT 1 FROM savings_payout_postings x WHERE x.savings_payout_request_id=p.id AND x.posting_type IN ('settlement','reservation_reversal'));
        IF matching_payouts<>1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Independently confirmed untransferred reservation required';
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
        OR (journal_type = 'payout_settlement' AND customer_count <> 0)
        OR (journal_type <> 'payout_settlement' AND customer_count <> 1)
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
    ELSEIF journal_type = 'payout_settlement' THEN
        IF NEW.hash_version <> 3 OR attribution_count <> 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid settlement seal version or attribution';
        END IF;
        SELECT COUNT(*) INTO reservation_count
        FROM ledger_transactions j
        JOIN savings_payout_requests p ON BINARY j.event_key = BINARY CONCAT('savings-payout:',p.id,':settlement')
        JOIN payout_disbursements pd ON pd.savings_payout_request_id = p.id AND pd.active_slot = 1
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id = p.id AND rp.posting_type = 'reservation'
        JOIN ledger_transactions rj ON rj.id = rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id = rj.id
        JOIN ledger_entries de ON de.ledger_transaction_id=j.id AND de.side='debit'
        JOIN ledger_accounts da ON da.id=de.ledger_account_id
        JOIN ledger_entries cr ON cr.ledger_transaction_id=j.id AND cr.side='credit'
        JOIN ledger_accounts ca ON ca.id=cr.ledger_account_id
        WHERE j.id=NEW.ledger_transaction_id AND p.status = 'processing' AND p.active_slot = 1 AND p.type = 'maturity'
            AND p.currency = 'GHS' AND p.net_amount > 0 AND p.net_amount = p.gross_amount AND p.deduction_amount = 0
            AND pd.status = 'transfer_recorded' AND pd.currency = 'GHS' AND pd.amount = p.net_amount
            AND pd.recorded_by = pd.prepared_by AND pd.recorded_at IS NOT NULL AND pd.transferred_at IS NOT NULL
            AND pd.external_reference IS NOT NULL AND pd.evidence_path IS NOT NULL AND pd.evidence_sha256 REGEXP '^[0-9a-f]{64}$'
            AND rp.currency = 'GHS' AND rp.amount = p.net_amount
            AND rj.transaction_type = 'payout_reservation' AND rs.hash_version = 2
            AND rs.total_debits = rp.amount AND rs.total_credits = rp.amount
            AND BINARY j.event_key = BINARY CONCAT('savings-payout:',p.id,':settlement')
            AND j.payment_id IS NULL AND j.reversal_of_id IS NULL
            AND j.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by,pd.prepared_by,pd.recorded_by)
            AND j.posted_at >= pd.recorded_at
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.payout_id')) = CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id')) = CAST(pd.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.reservation_journal_id')) = CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.source_account_id')) = CAST(pd.source_account_id AS CHAR)
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.evidence_sha256')) = BINARY pd.evidence_sha256
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.simulation')) = 'true'
            AND NEW.sealed_by=j.posted_by
            AND da.code='2003' AND da.type='liability' AND da.currency='GHS'
            AND ca.id=pd.source_ledger_account_id AND ca.type='asset' AND ca.currency='GHS'
            AND de.amount=p.net_amount AND cr.amount=p.net_amount;
        IF reservation_count <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid settlement journal or evidence linkage';
        END IF;
    ELSEIF journal_type='payout_reservation_reversal' THEN
        IF NEW.hash_version<>4 OR attribution_count<>0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid reversal seal version or attribution';
        END IF;
        SELECT COUNT(*) INTO reservation_count
        FROM ledger_transactions j JOIN savings_payout_requests p ON BINARY j.event_key=BINARY CONCAT('savings-payout:',p.id,':reservation-reversal')
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id=p.id AND rp.posting_type='reservation'
        JOIN ledger_transactions rj ON rj.id=rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id=rj.id
        LEFT JOIN payout_disbursements pd ON pd.savings_payout_request_id=p.id
        JOIN ledger_entries de ON de.ledger_transaction_id=j.id AND de.side='debit'
        JOIN ledger_accounts da ON da.id=de.ledger_account_id
        JOIN ledger_entries cr ON cr.ledger_transaction_id=j.id AND cr.side='credit'
        JOIN ledger_accounts ca ON ca.id=cr.ledger_account_id
        JOIN customer_ledger_entries ce ON ce.ledger_transaction_id=j.id AND ce.ledger_entry_id=cr.id
        WHERE j.id=NEW.ledger_transaction_id AND p.status IN ('approved','processing') AND p.active_slot=1 AND p.type='maturity'
            AND p.currency='GHS' AND p.net_amount>0 AND p.net_amount=p.gross_amount AND p.deduction_amount=0 AND p.settled_at IS NULL
            AND rp.amount=p.net_amount AND rp.currency='GHS' AND rj.transaction_type='payout_reservation'
            AND rs.hash_version=2 AND rs.total_debits=rp.amount AND rs.total_credits=rp.amount
            AND BINARY j.event_key=BINARY CONCAT('savings-payout:',p.id,':reservation-reversal')
            AND j.payment_id IS NULL AND j.reversal_of_id=rj.id AND j.posted_at>=rj.posted_at
            AND j.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.payout_id'))=CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.reservation_journal_id'))=CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.simulation'))='true'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.no_transfer_confirmed'))='true'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_reference')) REGEXP '^[A-Z0-9][A-Z0-9._/-]{2,190}$'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_sha256')) REGEXP '^[0-9a-f]{64}$'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_path')) LIKE CONCAT('payout-reversal-evidence/',p.id,'/%')
            AND CHAR_LENGTH(TRIM(JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.notes'))))>=20
            AND ((p.status='approved' AND pd.id IS NULL
                AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='reserved_only'
                AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id')),'null')='null')
                OR (p.status='processing' AND pd.id IS NOT NULL AND pd.active_slot=1
                    AND pd.amount=p.net_amount AND pd.currency=p.currency
                    AND pd.recorded_by IS NULL AND pd.recorded_at IS NULL AND pd.transferred_at IS NULL
                    AND pd.external_reference IS NULL AND pd.evidence_path IS NULL AND pd.evidence_sha256 IS NULL
                    AND pd.verified_at IS NULL AND pd.verified_by IS NULL AND pd.settled_at IS NULL
                    AND j.posted_by<>pd.prepared_by
                    AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id'))=CAST(pd.id AS CHAR)
                    AND ((pd.status='prepared' AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='prepared')
                        OR (pd.status='uncertain' AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='held_no_recorded_transfer'))))
            AND NEW.sealed_by=j.posted_by AND da.code='2003' AND ca.code='2001'
            AND da.type='liability' AND ca.type='liability' AND da.currency='GHS' AND ca.currency='GHS'
            AND de.amount=p.net_amount AND cr.amount=p.net_amount AND ce.amount=p.net_amount
            AND ce.user_id=p.user_id AND ce.savings_challenge_id=p.savings_challenge_id
            AND ce.entry_type='payout_reservation_reversal' AND ce.side='credit' AND ce.posted_at=j.posted_at;
        IF reservation_count<>1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid reversal journal or proof linkage';
        END IF;
    ELSE
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unsupported journal type';
    END IF;
END
SQL);
        DB::unprepared('DROP TRIGGER spp_reservation_validate_insert');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER spp_reservation_validate_insert
BEFORE INSERT ON savings_payout_postings
FOR EACH ROW
BEGIN
    DECLARE matching_reservations INT DEFAULT 0;

    IF NEW.posting_type NOT IN ('reservation','settlement','reservation_reversal') OR NEW.currency <> 'GHS' OR NEW.amount <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only GHS payout postings are released';
    END IF;

    IF NEW.posting_type = 'reservation' THEN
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
    ELSEIF NEW.posting_type='settlement' THEN
        SELECT COUNT(*) INTO matching_reservations
        FROM savings_payout_requests p
        JOIN payout_disbursements pd ON pd.savings_payout_request_id = p.id AND pd.active_slot = 1
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id = p.id AND rp.posting_type = 'reservation'
        JOIN ledger_transactions rj ON rj.id = rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id = rj.id
        JOIN ledger_transactions j ON j.id = NEW.ledger_transaction_id
        JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
        WHERE p.id=NEW.savings_payout_request_id AND p.status = 'processing' AND p.active_slot = 1 AND p.type = 'maturity'
            AND p.currency = 'GHS' AND p.net_amount > 0 AND p.net_amount = p.gross_amount AND p.deduction_amount = 0
            AND pd.status = 'transfer_recorded' AND pd.currency = 'GHS' AND pd.amount = p.net_amount
            AND pd.recorded_by = pd.prepared_by AND pd.recorded_at IS NOT NULL AND pd.transferred_at IS NOT NULL
            AND pd.external_reference IS NOT NULL AND pd.evidence_path IS NOT NULL AND pd.evidence_sha256 REGEXP '^[0-9a-f]{64}$'
            AND rp.currency = 'GHS' AND rp.amount = p.net_amount
            AND rj.transaction_type = 'payout_reservation' AND rs.hash_version = 2
            AND rs.total_debits = rp.amount AND rs.total_credits = rp.amount
            AND BINARY j.event_key = BINARY CONCAT('savings-payout:',p.id,':settlement')
            AND j.payment_id IS NULL AND j.reversal_of_id IS NULL
            AND j.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by,pd.prepared_by,pd.recorded_by)
            AND j.posted_at >= pd.recorded_at
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.payout_id')) = CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id')) = CAST(pd.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.reservation_journal_id')) = CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.source_account_id')) = CAST(pd.source_account_id AS CHAR)
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.evidence_sha256')) = BINARY pd.evidence_sha256
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.simulation')) = 'true'
            AND j.transaction_type='payout_settlement'
            AND NEW.amount=p.net_amount AND NEW.currency=p.currency
            AND j.posted_by=NEW.posted_by AND j.posted_at=NEW.posted_at
            AND ls.hash_version=3 AND ls.sealed_by=NEW.posted_by
            AND ls.entry_count=2 AND ls.customer_entry_count=0
            AND ls.total_debits=NEW.amount AND ls.total_credits=NEW.amount;
        IF matching_reservations <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A sealed matching settlement journal is required';
        END IF;
    ELSE
        SELECT COUNT(*) INTO matching_reservations FROM savings_payout_requests p
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id=p.id AND rp.posting_type='reservation'
        JOIN ledger_transactions rj ON rj.id=rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id=rj.id
        LEFT JOIN payout_disbursements pd ON pd.savings_payout_request_id=p.id
        JOIN ledger_transactions j ON j.id=NEW.ledger_transaction_id
        JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
        WHERE p.id=NEW.savings_payout_request_id AND p.status IN ('approved','processing') AND p.active_slot=1 AND p.type='maturity'
            AND p.currency='GHS' AND p.net_amount>0 AND p.net_amount=p.gross_amount AND p.deduction_amount=0 AND p.settled_at IS NULL
            AND rp.amount=p.net_amount AND rp.currency='GHS' AND rj.transaction_type='payout_reservation'
            AND rs.hash_version=2 AND rs.total_debits=rp.amount AND rs.total_credits=rp.amount
            AND BINARY j.event_key=BINARY CONCAT('savings-payout:',p.id,':reservation-reversal')
            AND j.payment_id IS NULL AND j.reversal_of_id=rj.id AND j.posted_at>=rj.posted_at
            AND j.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.payout_id'))=CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.reservation_journal_id'))=CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.simulation'))='true'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.no_transfer_confirmed'))='true'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_reference')) REGEXP '^[A-Z0-9][A-Z0-9._/-]{2,190}$'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_sha256')) REGEXP '^[0-9a-f]{64}$'
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_path')) LIKE CONCAT('payout-reversal-evidence/',p.id,'/%')
            AND CHAR_LENGTH(TRIM(JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.notes'))))>=20
            AND ((p.status='approved' AND pd.id IS NULL
                AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='reserved_only'
                AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id')),'null')='null')
                OR (p.status='processing' AND pd.id IS NOT NULL AND pd.active_slot=1
                    AND pd.amount=p.net_amount AND pd.currency=p.currency
                    AND pd.recorded_by IS NULL AND pd.recorded_at IS NULL AND pd.transferred_at IS NULL
                    AND pd.external_reference IS NULL AND pd.evidence_path IS NULL AND pd.evidence_sha256 IS NULL
                    AND pd.verified_at IS NULL AND pd.verified_by IS NULL AND pd.settled_at IS NULL
                    AND j.posted_by<>pd.prepared_by
                    AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id'))=CAST(pd.id AS CHAR)
                    AND ((pd.status='prepared' AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='prepared')
                        OR (pd.status='uncertain' AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='held_no_recorded_transfer'))))
            AND j.transaction_type='payout_reservation_reversal' AND NEW.amount=p.net_amount AND NEW.currency=p.currency
            AND j.posted_by=NEW.posted_by AND j.posted_at=NEW.posted_at AND ls.hash_version=4 AND ls.sealed_by=NEW.posted_by
            AND ls.entry_count=2 AND ls.customer_entry_count=1 AND ls.total_debits=NEW.amount AND ls.total_credits=NEW.amount;
        IF matching_reservations<>1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A sealed matching reversal journal is required';
        END IF;
    END IF;
END
SQL);
        DB::unprepared('DROP TRIGGER pd_disbursement_update');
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
        OR NOT (OLD.created_at <=> NEW.created_at) OR (NEW.status IN ('failed','cancelled') AND NEW.active_slot IS NOT NULL)
        OR (NEW.status NOT IN ('failed','cancelled') AND NOT (NEW.active_slot <=> 1))
        THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Instruction identity immutable';
    END IF;
    IF NOT ((OLD.status = 'prepared' AND NEW.status IN ('in_progress','uncertain','cancelled'))
        OR (OLD.status = 'in_progress' AND NEW.status IN ('transfer_recorded','uncertain'))
        OR (OLD.status = 'transfer_recorded' AND NEW.status IN ('uncertain','settled'))
        OR (OLD.status='uncertain' AND NEW.status='failed')) THEN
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
    IF NEW.status = 'settled' THEN
        IF NEW.verified_by IS NULL OR NEW.verified_at IS NULL OR NEW.settled_at IS NULL
            OR NEW.verified_at <> NEW.settled_at OR NEW.verified_at < OLD.recorded_at
            OR NEW.verification_notes IS NULL OR CHAR_LENGTH(TRIM(NEW.verification_notes)) < 20
            OR NEW.verified_by IN (OLD.prepared_by,OLD.recorded_by)
            OR NOT EXISTS (
                SELECT 1 FROM savings_payout_requests p
                JOIN savings_payout_postings sp ON sp.savings_payout_request_id=p.id AND sp.posting_type='settlement'
                JOIN savings_payout_postings rp ON rp.savings_payout_request_id=p.id AND rp.posting_type='reservation'
                JOIN ledger_transactions j ON j.id=sp.ledger_transaction_id
                JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
                WHERE p.id=OLD.savings_payout_request_id AND p.status='processing' AND p.active_slot=1
                    AND NEW.verified_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by)
                    AND sp.amount=OLD.amount AND sp.currency=OLD.currency AND sp.posted_by=NEW.verified_by
                    AND sp.posted_at=NEW.settled_at AND j.posted_at=NEW.settled_at AND j.posted_by=NEW.verified_by
                    AND j.transaction_type='payout_settlement' AND ls.hash_version=3 AND ls.sealed_by=NEW.verified_by
                    AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id'))=CAST(OLD.id AS CHAR)
                    AND BINARY JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.evidence_sha256'))=BINARY OLD.evidence_sha256
            ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Independent verification and sealed settlement posting required';
        END IF;
    ELSEIF NEW.status IN ('failed','cancelled') THEN
        IF OLD.recorded_at IS NOT NULL OR OLD.recorded_by IS NOT NULL OR OLD.transferred_at IS NOT NULL
            OR OLD.external_reference IS NOT NULL OR OLD.evidence_path IS NOT NULL OR OLD.evidence_sha256 IS NOT NULL
            OR OLD.verified_at IS NOT NULL OR OLD.verified_by IS NOT NULL
            OR NEW.verified_by IS NULL OR NEW.verified_at IS NULL OR NEW.settled_at IS NOT NULL
            OR NEW.verified_by=OLD.prepared_by OR NEW.verification_notes IS NULL OR CHAR_LENGTH(TRIM(NEW.verification_notes))<20
            OR NOT EXISTS (
                SELECT 1 FROM savings_payout_requests p
                JOIN savings_payout_postings sp ON sp.savings_payout_request_id=p.id AND sp.posting_type='reservation_reversal'
                JOIN ledger_transactions j ON j.id=sp.ledger_transaction_id
                JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
                WHERE p.id=OLD.savings_payout_request_id AND p.status='processing' AND p.active_slot=1
                    AND sp.amount=OLD.amount AND sp.currency=OLD.currency AND sp.posted_by=NEW.verified_by
                    AND sp.posted_at=NEW.verified_at AND j.posted_by=NEW.verified_by AND j.posted_at=NEW.verified_at
                    AND j.transaction_type='payout_reservation_reversal' AND ls.hash_version=4 AND ls.sealed_by=NEW.verified_by
                    AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id'))=CAST(OLD.id AS CHAR)
                    AND ((OLD.status='prepared' AND NEW.status='cancelled' AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='prepared')
                      OR (OLD.status='uncertain' AND NEW.status='failed' AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='held_no_recorded_transfer'))
            ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sealed independent no-transfer reversal posting required';
        END IF;
    ELSEIF NEW.verified_by IS NOT NULL OR NEW.verified_at IS NOT NULL OR NEW.verification_notes IS NOT NULL OR NEW.settled_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Settlement fields not allowed before settlement';
    END IF;
    IF NEW.status = 'uncertain' THEN
        IF NEW.exception_code <> 'transfer_outcome_uncertain' OR NEW.exception_code IS NULL
            OR NEW.exception_reason IS NULL OR CHAR_LENGTH(TRIM(NEW.exception_reason)) < 10 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hold reason required';
        END IF;
    ELSEIF NEW.status IN ('failed','cancelled') THEN
        IF NOT (OLD.exception_code <=> NEW.exception_code) OR NOT (OLD.exception_reason <=> NEW.exception_reason) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Original hold evidence cannot change';
        END IF;
    ELSEIF NEW.exception_code IS NOT NULL OR NEW.exception_reason IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected exception fields';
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
        OR (OLD.status = 'approved' AND NEW.status IN ('processing','failed'))
        OR (OLD.status = 'processing' AND NEW.status IN ('settled','failed'))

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

    IF NEW.status='failed' THEN
        IF NOT (NEW.exception_code <=> 'reservation_reversed') OR NEW.active_slot IS NOT NULL
            OR EXISTS (SELECT 1 FROM savings_payout_postings z WHERE z.savings_payout_request_id=OLD.id AND z.posting_type='settlement')
            OR NOT EXISTS (
                SELECT 1 FROM savings_payout_postings sp
                JOIN savings_payout_postings rp ON rp.savings_payout_request_id=OLD.id AND rp.posting_type='reservation'
                JOIN ledger_transactions j ON j.id=sp.ledger_transaction_id
                JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
                LEFT JOIN payout_disbursements d ON d.savings_payout_request_id=OLD.id
                WHERE sp.savings_payout_request_id=OLD.id AND sp.posting_type='reservation_reversal'
                    AND sp.amount=OLD.net_amount AND sp.currency=OLD.currency
                    AND j.transaction_type='payout_reservation_reversal' AND j.reversal_of_id=rp.ledger_transaction_id
                    AND ls.hash_version=4 AND ls.sealed_by=sp.posted_by
                    AND ((OLD.status='approved' AND d.id IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='reserved_only')
                        OR (OLD.status='processing' AND d.id IS NOT NULL AND d.active_slot IS NULL
                            AND d.verified_by=sp.posted_by AND d.verified_at=sp.posted_at
                            AND d.recorded_at IS NULL AND d.transferred_at IS NULL AND d.external_reference IS NULL
                            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id'))=CAST(d.id AS CHAR)
                            AND ((d.status='cancelled' AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='prepared')
                                OR (d.status='failed' AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.proof_case'))='held_no_recorded_transfer'))))
            ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Completed sealed reversal required before releasing payout slot';
        END IF;
    END IF;

    IF NEW.status IN ('cancelled', 'rejected', 'failed')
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

    IF NEW.status = 'settled' THEN
        IF NEW.settled_at IS NULL OR OLD.settled_at IS NOT NULL OR NOT EXISTS (
            SELECT 1 FROM payout_disbursements d
            JOIN savings_payout_postings sp ON sp.savings_payout_request_id=OLD.id AND sp.posting_type='settlement'
            JOIN ledger_transactions j ON j.id=sp.ledger_transaction_id
            JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
            WHERE d.savings_payout_request_id=OLD.id AND d.status='settled' AND d.active_slot=1
                AND d.amount=OLD.net_amount AND d.currency=OLD.currency AND d.settled_at=NEW.settled_at
                AND d.verified_at=NEW.settled_at AND d.verified_by=sp.posted_by
                AND sp.amount=OLD.net_amount AND sp.currency=OLD.currency AND sp.posted_at=NEW.settled_at
                AND j.transaction_type='payout_settlement' AND ls.hash_version=3 AND ls.sealed_by=sp.posted_by
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Settled instruction and sealed posting required';
        END IF;
    ELSEIF NOT (OLD.settled_at <=> NEW.settled_at) OR NEW.settled_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected settlement timestamp';
    END IF;
END
SQL);
    }

    public function down(): void
    {
        if (DB::table('ledger_transactions')->where('transaction_type','payout_reservation_reversal')->exists()
            || DB::table('savings_payout_postings')->where('posting_type','reservation_reversal')->exists()
            || DB::table('savings_payout_requests')->where('status','failed')->exists()
            || DB::table('payout_disbursements')->whereIn('status',['failed','cancelled'])->exists()) throw new RuntimeException('Reversal history exists; rollback forbidden.');
        DB::unprepared('DROP TRIGGER trg_ledger_type_insert');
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
    ELSEIF NEW.transaction_type = 'payout_settlement' THEN
        SELECT COUNT(*) INTO matching_payouts FROM savings_payout_requests p
        JOIN payout_disbursements pd ON pd.savings_payout_request_id = p.id AND pd.active_slot = 1
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id = p.id AND rp.posting_type = 'reservation'
        JOIN ledger_transactions rj ON rj.id = rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id = rj.id
        WHERE p.status = 'processing' AND p.active_slot = 1 AND p.type = 'maturity'
            AND p.currency = 'GHS' AND p.net_amount > 0 AND p.net_amount = p.gross_amount AND p.deduction_amount = 0
            AND pd.status = 'transfer_recorded' AND pd.currency = 'GHS' AND pd.amount = p.net_amount
            AND pd.recorded_by = pd.prepared_by AND pd.recorded_at IS NOT NULL AND pd.transferred_at IS NOT NULL
            AND pd.external_reference IS NOT NULL AND pd.evidence_path IS NOT NULL AND pd.evidence_sha256 REGEXP '^[0-9a-f]{64}$'
            AND rp.currency = 'GHS' AND rp.amount = p.net_amount
            AND rj.transaction_type = 'payout_reservation' AND rs.hash_version = 2
            AND rs.total_debits = rp.amount AND rs.total_credits = rp.amount
            AND BINARY NEW.event_key = BINARY CONCAT('savings-payout:',p.id,':settlement')
            AND NEW.payment_id IS NULL AND NEW.reversal_of_id IS NULL
            AND NEW.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by,pd.prepared_by,pd.recorded_by)
            AND NEW.posted_at >= pd.recorded_at
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.payout_id')) = CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.disbursement_id')) = CAST(pd.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.reservation_journal_id')) = CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.source_account_id')) = CAST(pd.source_account_id AS CHAR)
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.evidence_sha256')) = BINARY pd.evidence_sha256
            AND JSON_UNQUOTE(JSON_EXTRACT(NEW.metadata,'$.simulation')) = 'true'
            AND NOT EXISTS (SELECT 1 FROM savings_payout_postings x WHERE x.savings_payout_request_id=p.id AND x.posting_type IN ('settlement','reservation_reversal'));
        IF matching_payouts <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Recorded disbursement and independent settlement officer required';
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
        OR (journal_type = 'payout_settlement' AND customer_count <> 0)
        OR (journal_type <> 'payout_settlement' AND customer_count <> 1)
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
    ELSEIF journal_type = 'payout_settlement' THEN
        IF NEW.hash_version <> 3 OR attribution_count <> 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid settlement seal version or attribution';
        END IF;
        SELECT COUNT(*) INTO reservation_count
        FROM ledger_transactions j
        JOIN savings_payout_requests p ON BINARY j.event_key = BINARY CONCAT('savings-payout:',p.id,':settlement')
        JOIN payout_disbursements pd ON pd.savings_payout_request_id = p.id AND pd.active_slot = 1
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id = p.id AND rp.posting_type = 'reservation'
        JOIN ledger_transactions rj ON rj.id = rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id = rj.id
        JOIN ledger_entries de ON de.ledger_transaction_id=j.id AND de.side='debit'
        JOIN ledger_accounts da ON da.id=de.ledger_account_id
        JOIN ledger_entries cr ON cr.ledger_transaction_id=j.id AND cr.side='credit'
        JOIN ledger_accounts ca ON ca.id=cr.ledger_account_id
        WHERE j.id=NEW.ledger_transaction_id AND p.status = 'processing' AND p.active_slot = 1 AND p.type = 'maturity'
            AND p.currency = 'GHS' AND p.net_amount > 0 AND p.net_amount = p.gross_amount AND p.deduction_amount = 0
            AND pd.status = 'transfer_recorded' AND pd.currency = 'GHS' AND pd.amount = p.net_amount
            AND pd.recorded_by = pd.prepared_by AND pd.recorded_at IS NOT NULL AND pd.transferred_at IS NOT NULL
            AND pd.external_reference IS NOT NULL AND pd.evidence_path IS NOT NULL AND pd.evidence_sha256 REGEXP '^[0-9a-f]{64}$'
            AND rp.currency = 'GHS' AND rp.amount = p.net_amount
            AND rj.transaction_type = 'payout_reservation' AND rs.hash_version = 2
            AND rs.total_debits = rp.amount AND rs.total_credits = rp.amount
            AND BINARY j.event_key = BINARY CONCAT('savings-payout:',p.id,':settlement')
            AND j.payment_id IS NULL AND j.reversal_of_id IS NULL
            AND j.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by,pd.prepared_by,pd.recorded_by)
            AND j.posted_at >= pd.recorded_at
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.payout_id')) = CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id')) = CAST(pd.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.reservation_journal_id')) = CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.source_account_id')) = CAST(pd.source_account_id AS CHAR)
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.evidence_sha256')) = BINARY pd.evidence_sha256
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.simulation')) = 'true'
            AND NEW.sealed_by=j.posted_by
            AND da.code='2003' AND da.type='liability' AND da.currency='GHS'
            AND ca.id=pd.source_ledger_account_id AND ca.type='asset' AND ca.currency='GHS'
            AND de.amount=p.net_amount AND cr.amount=p.net_amount;
        IF reservation_count <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid settlement journal or evidence linkage';
        END IF;
    ELSE
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unsupported journal type';
    END IF;
END
SQL);
        DB::unprepared('DROP TRIGGER spp_reservation_validate_insert');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER spp_reservation_validate_insert
BEFORE INSERT ON savings_payout_postings
FOR EACH ROW
BEGIN
    DECLARE matching_reservations INT DEFAULT 0;

    IF NEW.posting_type NOT IN ('reservation','settlement') OR NEW.currency <> 'GHS' OR NEW.amount <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only GHS reservation or settlement posting is released';
    END IF;

    IF NEW.posting_type = 'reservation' THEN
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
    ELSE
        SELECT COUNT(*) INTO matching_reservations
        FROM savings_payout_requests p
        JOIN payout_disbursements pd ON pd.savings_payout_request_id = p.id AND pd.active_slot = 1
        JOIN savings_payout_postings rp ON rp.savings_payout_request_id = p.id AND rp.posting_type = 'reservation'
        JOIN ledger_transactions rj ON rj.id = rp.ledger_transaction_id
        JOIN ledger_journal_seals rs ON rs.ledger_transaction_id = rj.id
        JOIN ledger_transactions j ON j.id = NEW.ledger_transaction_id
        JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
        WHERE p.id=NEW.savings_payout_request_id AND p.status = 'processing' AND p.active_slot = 1 AND p.type = 'maturity'
            AND p.currency = 'GHS' AND p.net_amount > 0 AND p.net_amount = p.gross_amount AND p.deduction_amount = 0
            AND pd.status = 'transfer_recorded' AND pd.currency = 'GHS' AND pd.amount = p.net_amount
            AND pd.recorded_by = pd.prepared_by AND pd.recorded_at IS NOT NULL AND pd.transferred_at IS NOT NULL
            AND pd.external_reference IS NOT NULL AND pd.evidence_path IS NOT NULL AND pd.evidence_sha256 REGEXP '^[0-9a-f]{64}$'
            AND rp.currency = 'GHS' AND rp.amount = p.net_amount
            AND rj.transaction_type = 'payout_reservation' AND rs.hash_version = 2
            AND rs.total_debits = rp.amount AND rs.total_credits = rp.amount
            AND BINARY j.event_key = BINARY CONCAT('savings-payout:',p.id,':settlement')
            AND j.payment_id IS NULL AND j.reversal_of_id IS NULL
            AND j.posted_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by,pd.prepared_by,pd.recorded_by)
            AND j.posted_at >= pd.recorded_at
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.payout_id')) = CAST(p.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id')) = CAST(pd.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.reservation_journal_id')) = CAST(rj.id AS CHAR)
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.source_account_id')) = CAST(pd.source_account_id AS CHAR)
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.evidence_sha256')) = BINARY pd.evidence_sha256
            AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.simulation')) = 'true'
            AND j.transaction_type='payout_settlement'
            AND NEW.amount=p.net_amount AND NEW.currency=p.currency
            AND j.posted_by=NEW.posted_by AND j.posted_at=NEW.posted_at
            AND ls.hash_version=3 AND ls.sealed_by=NEW.posted_by
            AND ls.entry_count=2 AND ls.customer_entry_count=0
            AND ls.total_debits=NEW.amount AND ls.total_credits=NEW.amount;
        IF matching_reservations <> 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A sealed matching settlement journal is required';
        END IF;
    END IF;
END
SQL);
        DB::unprepared('DROP TRIGGER pd_disbursement_update');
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
        THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Instruction identity immutable';
    END IF;
    IF NOT ((OLD.status = 'prepared' AND NEW.status IN ('in_progress','uncertain'))
        OR (OLD.status = 'in_progress' AND NEW.status IN ('transfer_recorded','uncertain'))
        OR (OLD.status = 'transfer_recorded' AND NEW.status IN ('uncertain','settled'))) THEN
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
    IF NEW.status = 'settled' THEN
        IF NEW.verified_by IS NULL OR NEW.verified_at IS NULL OR NEW.settled_at IS NULL
            OR NEW.verified_at <> NEW.settled_at OR NEW.verified_at < OLD.recorded_at
            OR NEW.verification_notes IS NULL OR CHAR_LENGTH(TRIM(NEW.verification_notes)) < 20
            OR NEW.verified_by IN (OLD.prepared_by,OLD.recorded_by)
            OR NOT EXISTS (
                SELECT 1 FROM savings_payout_requests p
                JOIN savings_payout_postings sp ON sp.savings_payout_request_id=p.id AND sp.posting_type='settlement'
                JOIN savings_payout_postings rp ON rp.savings_payout_request_id=p.id AND rp.posting_type='reservation'
                JOIN ledger_transactions j ON j.id=sp.ledger_transaction_id
                JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
                WHERE p.id=OLD.savings_payout_request_id AND p.status='processing' AND p.active_slot=1
                    AND NEW.verified_by NOT IN (p.user_id,p.assigned_to,p.reviewed_by,p.authorized_by,rp.posted_by)
                    AND sp.amount=OLD.amount AND sp.currency=OLD.currency AND sp.posted_by=NEW.verified_by
                    AND sp.posted_at=NEW.settled_at AND j.posted_at=NEW.settled_at AND j.posted_by=NEW.verified_by
                    AND j.transaction_type='payout_settlement' AND ls.hash_version=3 AND ls.sealed_by=NEW.verified_by
                    AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id'))=CAST(OLD.id AS CHAR)
                    AND BINARY JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.evidence_sha256'))=BINARY OLD.evidence_sha256
            ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Independent verification and sealed settlement posting required';
        END IF;
    ELSEIF NEW.verified_by IS NOT NULL OR NEW.verified_at IS NOT NULL OR NEW.verification_notes IS NOT NULL OR NEW.settled_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Settlement fields not allowed before settlement';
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
        OR (OLD.status = 'processing' AND NEW.status = 'settled')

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

    IF NEW.status = 'settled' THEN
        IF NEW.settled_at IS NULL OR OLD.settled_at IS NOT NULL OR NOT EXISTS (
            SELECT 1 FROM payout_disbursements d
            JOIN savings_payout_postings sp ON sp.savings_payout_request_id=OLD.id AND sp.posting_type='settlement'
            JOIN ledger_transactions j ON j.id=sp.ledger_transaction_id
            JOIN ledger_journal_seals ls ON ls.ledger_transaction_id=j.id
            WHERE d.savings_payout_request_id=OLD.id AND d.status='settled' AND d.active_slot=1
                AND d.amount=OLD.net_amount AND d.currency=OLD.currency AND d.settled_at=NEW.settled_at
                AND d.verified_at=NEW.settled_at AND d.verified_by=sp.posted_by
                AND sp.amount=OLD.net_amount AND sp.currency=OLD.currency AND sp.posted_at=NEW.settled_at
                AND j.transaction_type='payout_settlement' AND ls.hash_version=3 AND ls.sealed_by=sp.posted_by
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Settled instruction and sealed posting required';
        END IF;
    ELSEIF NOT (OLD.settled_at <=> NEW.settled_at) OR NEW.settled_at IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unexpected settlement timestamp';
    END IF;
END
SQL);
    }
};
