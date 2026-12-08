<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'external_reconciliation_findings',
            function (Blueprint $table) {

                $table->id();

                $table->foreignId('external_reconciliation_run_id')
                    ->constrained(
                        'external_reconciliation_runs',
                        indexName: 'erf_run_fk'
                    )
                    ->restrictOnDelete();

                $table->char('finding_key', 64);

                $table->string('exception_code', 100);

                $table->enum('severity', [
                    'warning',
                    'high',
                    'critical',
                ]);

                $table->string('subject_type', 100);

                $table->unsignedBigInteger('subject_id');

                $table->text('description');

                $table->decimal('expected_amount', 24, 2)
                    ->nullable();

                $table->decimal('actual_amount', 24, 2)
                    ->nullable();

                $table->json('evidence')->nullable();

                $table->timestamp('created_at')->useCurrent();

                $table->unique(
                    [
                        'external_reconciliation_run_id',
                        'finding_key',
                    ],
                    'erf_run_finding_unique'
                );

                $table->index([
                    'exception_code',
                    'severity',
                ]);
            }
        );

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_erf_no_update
BEFORE UPDATE ON external_reconciliation_findings
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Reconciliation findings are immutable';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_erf_no_delete
BEFORE DELETE ON external_reconciliation_findings
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Reconciliation findings cannot be deleted';
END
SQL);
    }

    public function down(): void
    {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_erf_no_update'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_erf_no_delete'
        );

        Schema::dropIfExists(
            'external_reconciliation_findings'
        );
    }
};
