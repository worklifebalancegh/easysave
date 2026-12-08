<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_reconciliation_exceptions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('financial_reconciliation_run_id')
                ->constrained(
                    table: 'financial_reconciliation_runs',
                    indexName: 'fin_recon_exceptions_run_id_fk'
                )
                ->restrictOnDelete();

            $table->string('exception_code', 60);
            $table->string('severity', 20)->default('high');

            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();

            $table->text('description');

            $table->decimal('expected_amount', 15, 2)->nullable();
            $table->decimal('actual_amount', 15, 2)->nullable();

            $table->string('status', 20)->default('open');

            $table->foreignId('resolved_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();

            // Investigation
            $table->foreignId('investigated_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('investigation_started_at')
                ->nullable();

            $table->longText('investigation_notes')
                ->nullable();

            $table->longText('resolution_evidence')
                ->nullable();

            $table->string('corrective_reference', 120)
                ->nullable();

            // Custom short foreign key name (41 chars)
            $table->foreignId('resolution_requested_by')
                ->nullable()
                ->constrained(
                    table: 'users',
                    indexName: 'fin_recon_exc_res_req_by_fk'
                )
                ->restrictOnDelete();

            $table->timestamp('resolution_requested_at')
                ->nullable();

            $table->foreignId('rejected_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();

            $table->index(['status', 'severity'], 'fin_recon_exceptions_status_severity_idx');
            $table->index(['reference_type', 'reference_id'], 'fin_recon_exceptions_ref_type_id_idx');
            $table->index(['status', 'exception_code', 'severity'], 'finance_exception_filter_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_reconciliation_exceptions');
    }
};
