<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('external_reconciliation_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('run_reference')->unique();

            $table->foreignId('external_statement_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('initiated_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->decimal('provider_opening_balance', 24, 2);
            $table->decimal('provider_closing_balance', 24, 2);

            $table->decimal('gl_opening_balance', 24, 2);
            $table->decimal('gl_closing_balance', 24, 2);

            $table->decimal('opening_difference', 24, 2);
            $table->decimal('closing_difference', 24, 2);

            $table->unsignedInteger('total_transactions');
            $table->unsignedInteger('matched_transactions');
            $table->unsignedInteger('unmatched_transactions');
            $table->unsignedInteger('unmatched_gl_entries');

            $table->enum('status', [
                'reconciled',
                'discrepancy',
            ]);

            $table->json('summary')->nullable();

            $table->timestamp('snapshot_started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_reconciliation_runs');
    }
};
