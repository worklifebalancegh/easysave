<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'external_transaction_matches',
            function (Blueprint $table) {

                $table->foreignId('external_match_proposal_id')
                    ->nullable()
                    ->unique()
                    ->constrained(
                        'external_match_proposals',
                        indexName: 'etm_proposal_fk'
                    )
                    ->restrictOnDelete();
            }
        );

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_etm_require_proposal
BEFORE INSERT ON external_transaction_matches
FOR EACH ROW
BEGIN
    DECLARE valid_proposal INT DEFAULT 0;

    IF NEW.external_match_proposal_id IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Matching proposal required';
    END IF;

    IF NEW.matched_by IS NULL
       OR NEW.verified_by IS NULL
       OR NEW.matched_by = NEW.verified_by
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Independent match verification required';
    END IF;

    SELECT COUNT(*)
    INTO valid_proposal
    FROM external_match_proposals
    WHERE id = NEW.external_match_proposal_id
      AND status = 'pending'
      AND external_statement_transaction_id =
          NEW.external_statement_transaction_id
      AND ledger_entry_id = NEW.ledger_entry_id
      AND proposed_amount = NEW.matched_amount
      AND proposed_by = NEW.matched_by;

    IF valid_proposal <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Invalid or missing matching proposal';
    END IF;
END
SQL);
    }

    public function down(): void
    {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_etm_require_proposal'
        );

        Schema::table(
            'external_transaction_matches',
            function (Blueprint $table) {

                $table->dropForeign('etm_proposal_fk');

                $table->dropUnique([
                    'external_match_proposal_id',
                ]);

                $table->dropColumn(
                    'external_match_proposal_id'
                );
            }
        );
    }
};
