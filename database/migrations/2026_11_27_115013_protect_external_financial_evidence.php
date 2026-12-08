<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE external_statement_transactions
            ADD CONSTRAINT est_positive_amount
            CHECK (amount > 0)
        ");

        DB::statement("
            ALTER TABLE external_statements
            ADD CONSTRAINT es_valid_period
            CHECK (period_end_at > period_start_at)
        ");

        DB::statement("
            ALTER TABLE external_transaction_matches
            ADD CONSTRAINT etm_independent_verification
            CHECK (matched_by <> verified_by)
        ");

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ext_statement_final_update
BEFORE UPDATE ON external_statements
FOR EACH ROW
BEGIN
    IF OLD.status IN ('verified', 'rejected') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Finalized external statement is immutable';
    END IF;

    IF NEW.status = 'verified'
       AND (
           NEW.verified_by IS NULL
           OR NEW.verified_at IS NULL
           OR NEW.verified_by = NEW.imported_by
       ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent statement verification required';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ext_transaction_insert
BEFORE INSERT ON external_statement_transactions
FOR EACH ROW
BEGIN
    DECLARE parent_status VARCHAR(30);
    DECLARE parent_account BIGINT UNSIGNED;

    SELECT status, external_financial_account_id
    INTO parent_status, parent_account
    FROM external_statements
    WHERE id = NEW.external_statement_id
    FOR UPDATE;

    IF parent_status IS NULL
       OR parent_status <> 'draft'
       OR parent_account <> NEW.external_financial_account_id
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Cannot append transaction to submitted statement';
    END IF;
END
SQL);

        $immutableTables = [
            'external_statement_transactions' => 'ext_txn',
            'external_statement_reviews' => 'ext_review',
            'external_transaction_matches' => 'ext_match',
            'external_reconciliation_runs' => 'ext_run',
        ];

        foreach ($immutableTables as $table => $prefix) {
            DB::unprepared("
                CREATE TRIGGER trg_{$prefix}_no_update
                BEFORE UPDATE ON {$table}
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT =
                        'External financial evidence is immutable';
                END
            ");

            DB::unprepared("
                CREATE TRIGGER trg_{$prefix}_no_delete
                BEFORE DELETE ON {$table}
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT =
                        'External financial evidence cannot be deleted';
                END
            ");
        }

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ext_statement_no_delete
BEFORE DELETE ON external_statements
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'External statements cannot be deleted';
END
SQL);
    }

    public function down(): void
    {
        foreach ([
            'trg_ext_statement_no_delete',
            'trg_ext_statement_final_update',
            'trg_ext_transaction_insert',
            'trg_ext_txn_no_update',
            'trg_ext_txn_no_delete',
            'trg_ext_review_no_update',
            'trg_ext_review_no_delete',
            'trg_ext_match_no_update',
            'trg_ext_match_no_delete',
            'trg_ext_run_no_update',
            'trg_ext_run_no_delete',
        ] as $trigger) {
            DB::unprepared(
                'DROP TRIGGER IF EXISTS ' . $trigger
            );
        }

        DB::statement("
            ALTER TABLE external_transaction_matches
            DROP CHECK etm_independent_verification
        ");

        DB::statement("
            ALTER TABLE external_statements
            DROP CHECK es_valid_period
        ");

        DB::statement("
            ALTER TABLE external_statement_transactions
            DROP CHECK est_positive_amount
        ");
    }
};
