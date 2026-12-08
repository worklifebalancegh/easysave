<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $protectedTables = [
            'ledger_entries' => 'gl',
            'customer_ledger_entries' => 'customer_gl',
            'contribution_account_attributions' => 'attribution',
        ];

        foreach ($protectedTables as $table => $prefix) {

            DB::unprepared("
                CREATE TRIGGER trg_{$prefix}_sealed_insert
                BEFORE INSERT ON {$table}
                FOR EACH ROW
                BEGIN

                    DECLARE journal_id BIGINT UNSIGNED;
                    DECLARE seal_count INT DEFAULT 0;

                    SELECT id INTO journal_id
                    FROM ledger_transactions
                    WHERE id = NEW.ledger_transaction_id
                    FOR UPDATE;

                    SELECT COUNT(*) INTO seal_count
                    FROM ledger_journal_seals
                    WHERE ledger_transaction_id =
                        NEW.ledger_transaction_id
                    FOR UPDATE;

                    IF seal_count > 0 THEN

                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT =
                                'Cannot insert into a sealed journal';

                    END IF;

                END
            ");
        }

        $immutableTables = [
            'ledger_journal_seals' => 'journal_seal',
            'contribution_account_attributions' => 'contrib_attr',
        ];

        foreach ($immutableTables as $table => $prefix) {

            foreach (['UPDATE', 'DELETE'] as $operation) {

                $suffix = strtolower($operation);

                DB::unprepared("
                    CREATE TRIGGER trg_{$prefix}_no_{$suffix}
                    BEFORE {$operation} ON {$table}
                    FOR EACH ROW
                    BEGIN

                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT =
                                'Financial evidence is immutable';

                    END
                ");
            }
        }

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
    }

    public function down(): void
    {
        $triggers = [
            'trg_gl_sealed_insert',
            'trg_customer_gl_sealed_insert',
            'trg_attribution_sealed_insert',
            'trg_journal_seal_no_update',
            'trg_journal_seal_no_delete',
            'trg_contrib_attr_no_update',
            'trg_contrib_attr_no_delete',
            'trg_journal_seal_validate_insert',
        ];

        foreach ($triggers as $trigger) {

            DB::unprepared(
                "DROP TRIGGER IF EXISTS {$trigger}"
            );
        }
    }
};
