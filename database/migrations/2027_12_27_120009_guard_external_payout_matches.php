<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(),['mysql','mariadb'],true)) throw new RuntimeException('MySQL/MariaDB required.');
        $triggers=DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',DB::connection()->getDatabaseName())
            ->pluck('ACTION_STATEMENT','TRIGGER_NAME')->all();
        if (!str_contains((string)($triggers['trg_etm_require_proposal']??''),'Invalid or missing matching proposal')
            || !str_contains((string)($triggers['spr_before_update']??''),'Completed sealed reversal required')
            || isset($triggers['trg_etm_validate_financial_source'])) {
            throw new RuntimeException('Expected Phase 3D.4C.3 and existing match proposal trigger.');
        }
        // Separate guard preserves the original proposal trigger. Existing rows are not rewritten.
        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_etm_validate_financial_source
BEFORE INSERT ON external_transaction_matches
FOR EACH ROW
BEGIN
    DECLARE tx_direction VARCHAR(10);
    DECLARE valid_source INT DEFAULT 0;

    SELECT direction INTO tx_direction
    FROM external_statement_transactions WHERE id=NEW.external_statement_transaction_id;

    IF NEW.verified_at IS NULL OR NEW.matched_at IS NULL OR NEW.matched_amount<=0
        OR NEW.matching_evidence IS NULL OR CHAR_LENGTH(TRIM(NEW.matching_evidence))<20 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Verified financial match evidence required';
    END IF;

    IF tx_direction='debit' THEN
        SELECT COUNT(*) INTO valid_source
        FROM external_statement_transactions t
        JOIN external_statements s ON s.id=t.external_statement_id
        JOIN external_financial_accounts a ON a.id=t.external_financial_account_id
        JOIN ledger_entries e ON e.id=NEW.ledger_entry_id
        JOIN ledger_accounts la ON la.id=e.ledger_account_id
        JOIN ledger_transactions j ON j.id=e.ledger_transaction_id
        JOIN ledger_journal_seals seal ON seal.ledger_transaction_id=j.id
        JOIN savings_payout_postings sp ON sp.ledger_transaction_id=j.id AND sp.posting_type='settlement'
        JOIN savings_payout_requests p ON p.id=sp.savings_payout_request_id
        JOIN payout_disbursements d ON d.savings_payout_request_id=p.id AND d.active_slot=1
        WHERE t.id=NEW.external_statement_transaction_id
          AND s.status='verified' AND s.verified_at IS NOT NULL AND s.imported_by<>s.verified_by
          AND s.external_financial_account_id=a.id AND a.verified_at IS NOT NULL
          AND t.currency='GHS' AND s.currency=t.currency AND a.currency=t.currency AND la.currency=t.currency
          AND la.type='asset' AND e.ledger_account_id=a.ledger_account_id AND e.side='credit'
          AND t.amount=e.amount AND e.amount=NEW.matched_amount AND d.amount=t.amount AND d.currency=t.currency
          AND p.net_amount=t.amount AND sp.amount=t.amount AND sp.currency=t.currency
          AND d.source_account_id=a.id AND d.source_ledger_account_id=e.ledger_account_id
          AND BINARY d.external_reference=BINARY t.provider_transaction_id
          AND j.transaction_type='payout_settlement' AND seal.hash_version=3
          AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.simulation'))='true'
          AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.disbursement_id'))=CAST(d.id AS CHAR)
          AND JSON_UNQUOTE(JSON_EXTRACT(j.metadata,'$.source_account_id'))=CAST(a.id AS CHAR)
          AND p.status='settled' AND p.active_slot=1 AND d.status='settled'
          AND d.settled_at=j.posted_at AND p.settled_at=j.posted_at
          AND NEW.verified_by NOT IN (p.user_id,d.prepared_by,d.recorded_by,d.verified_by)
          AND t.transaction_at>=s.period_start_at AND t.transaction_at<s.period_end_at
          AND j.posted_at>=s.period_start_at AND j.posted_at<s.period_end_at
          AND d.transferred_at>=s.period_start_at AND d.transferred_at<s.period_end_at;
    ELSEIF tx_direction='credit' THEN
        SELECT COUNT(*) INTO valid_source
        FROM external_statement_transactions t
        JOIN external_statements s ON s.id=t.external_statement_id
        JOIN external_financial_accounts a ON a.id=t.external_financial_account_id
        JOIN ledger_entries e ON e.id=NEW.ledger_entry_id
        JOIN ledger_accounts la ON la.id=e.ledger_account_id
        JOIN ledger_transactions j ON j.id=e.ledger_transaction_id
        JOIN ledger_journal_seals seal ON seal.ledger_transaction_id=j.id
        JOIN payments p ON p.id=j.payment_id
        JOIN payment_reconciliations r ON r.payment_id=p.id
        JOIN wallet_transactions w ON w.id=r.wallet_transaction_id
        WHERE t.id=NEW.external_statement_transaction_id
          AND s.status='verified' AND s.verified_at IS NOT NULL AND s.imported_by<>s.verified_by
          AND s.external_financial_account_id=a.id AND a.verified_at IS NOT NULL
          AND t.currency='GHS' AND s.currency=t.currency AND a.currency=t.currency AND la.currency=t.currency
          AND la.type='asset' AND e.ledger_account_id=a.ledger_account_id AND e.side='debit'
          AND t.amount=e.amount AND e.amount=NEW.matched_amount
          AND p.amount=t.amount AND w.amount=t.amount AND p.currency=t.currency AND w.currency=t.currency
          AND w.payment_destination_id=a.payment_destination_id AND p.payment_destination_id=w.payment_destination_id
          AND BINARY w.provider_transaction_id=BINARY t.provider_transaction_id
          AND (t.wallet_transaction_id IS NULL OR t.wallet_transaction_id=w.id)
          AND p.status='approved' AND w.status='consumed' AND j.transaction_type='contribution' AND seal.hash_version=1
          AND t.transaction_at>=s.period_start_at AND t.transaction_at<s.period_end_at
          AND j.posted_at>=s.period_start_at AND j.posted_at<s.period_end_at;
    END IF;
    IF valid_source<>1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Statement transaction has no eligible sealed financial source';
    END IF;
END
SQL);
    }

    public function down(): void
    {
        if (DB::table('external_transaction_matches as m')->join('external_statement_transactions as t','t.id','=','m.external_statement_transaction_id')
            ->where('t.direction','debit')->exists()) {
            throw new RuntimeException('Cannot roll back after outgoing matches exist.');
        }
        DB::unprepared('DROP TRIGGER IF EXISTS trg_etm_validate_financial_source');
    }
};
