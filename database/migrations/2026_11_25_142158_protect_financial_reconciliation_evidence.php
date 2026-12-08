<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;


return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_fin_checks_no_update
BEFORE UPDATE ON financial_reconciliation_checks
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Reconciliation check evidence is immutable';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_fin_checks_no_delete
BEFORE DELETE ON financial_reconciliation_checks
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Reconciliation check evidence cannot be deleted';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_fin_checks_validate_insert
BEFORE INSERT ON financial_reconciliation_checks
FOR EACH ROW
BEGIN
    DECLARE run_status VARCHAR(40);

    SELECT status INTO run_status
    FROM financial_reconciliation_runs
    WHERE id = NEW.financial_reconciliation_run_id
    FOR UPDATE;

    IF run_status IS NULL OR run_status <> 'running' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Checks can only be added to running reconciliations';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_fin_runs_protect_finalized
BEFORE UPDATE ON financial_reconciliation_runs
FOR EACH ROW
BEGIN
    IF OLD.status IN (
        'completed',
        'completed_with_exceptions',
        'failed'
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Finalized reconciliation runs are immutable';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_fin_runs_no_delete
BEFORE DELETE ON financial_reconciliation_runs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Financial reconciliation runs cannot be deleted';
END
SQL);
    }

    public function down(): void
    {
        foreach ([
            'trg_fin_runs_no_delete',
            'trg_fin_runs_protect_finalized',
            'trg_fin_checks_validate_insert',
            'trg_fin_checks_no_delete',
            'trg_fin_checks_no_update',
        ] as $trigger) {
            DB::unprepared(
                'DROP TRIGGER IF EXISTS ' . $trigger
            );
        }
    }
};
