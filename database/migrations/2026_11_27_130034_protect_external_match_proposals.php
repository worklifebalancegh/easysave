<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_emp_insert_guard
BEFORE INSERT ON external_match_proposals
FOR EACH ROW
BEGIN
    IF NEW.status <> 'pending'
       OR NEW.proposed_amount <= 0
       OR NEW.reviewed_by IS NOT NULL
       OR NEW.reviewed_at IS NOT NULL
       OR NEW.review_notes IS NOT NULL
       OR NEW.external_transaction_match_id IS NOT NULL
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid initial matching proposal';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_emp_update_guard
BEFORE UPDATE ON external_match_proposals
FOR EACH ROW
BEGIN
    DECLARE valid_match INT DEFAULT 0;

    IF OLD.status <> 'pending' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Finalized matching proposal is immutable';
    END IF;

    IF NOT (OLD.id <=> NEW.id)
       OR NOT (
           OLD.proposal_reference
           <=> NEW.proposal_reference
       )
       OR NOT (
           OLD.external_statement_transaction_id
           <=> NEW.external_statement_transaction_id
       )
       OR NOT (OLD.ledger_entry_id <=> NEW.ledger_entry_id)
       OR NOT (OLD.proposed_amount <=> NEW.proposed_amount)
       OR NOT (OLD.proposed_by <=> NEW.proposed_by)
       OR NOT (OLD.proposal_notes <=> NEW.proposal_notes)
       OR NOT (OLD.proposed_at <=> NEW.proposed_at)
       OR NOT (OLD.evidence_snapshot <=> NEW.evidence_snapshot)
       OR NOT (OLD.created_at <=> NEW.created_at)
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Original proposal evidence is immutable';
    END IF;

    IF NEW.status NOT IN ('approved', 'rejected') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid matching proposal transition';
    END IF;

    IF NEW.reviewed_by IS NULL
       OR NEW.reviewed_at IS NULL
       OR NEW.review_notes IS NULL
       OR NEW.reviewed_by = NEW.proposed_by
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent matching review required';
    END IF;

    IF NEW.status = 'approved' THEN

        SELECT COUNT(*)
        INTO valid_match
        FROM external_transaction_matches
        WHERE id = NEW.external_transaction_match_id
          AND external_statement_transaction_id =
              NEW.external_statement_transaction_id
          AND ledger_entry_id = NEW.ledger_entry_id
          AND matched_amount = NEW.proposed_amount
          AND matched_by = NEW.proposed_by
          AND verified_by = NEW.reviewed_by;

        IF valid_match <> 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'Approved proposal requires valid finalized match';
        END IF;

    ELSE
        IF NEW.external_transaction_match_id IS NOT NULL THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'Rejected proposal cannot have finalized match';
        END IF;
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_emp_no_delete
BEFORE DELETE ON external_match_proposals
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Matching proposals cannot be deleted';
END
SQL);
    }

    public function down(): void
    {
        foreach ([
            'trg_emp_insert_guard',
            'trg_emp_update_guard',
            'trg_emp_no_delete',
        ] as $trigger) {
            DB::unprepared(
                'DROP TRIGGER IF EXISTS ' . $trigger
            );
        }
    }
};
