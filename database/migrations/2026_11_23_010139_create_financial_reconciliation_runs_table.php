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
        Schema::create('financial_reconciliation_runs', function (Blueprint $table) {
            $table->id();

            $table->uuid('run_reference')->unique();

            $table->date('as_of_date');

            $table->string('status', 25)->default('running');

            $table->unsignedInteger('total_checks')->default(0);
            $table->unsignedInteger('passed_checks')->default(0);
            $table->unsignedInteger('failed_checks')->default(0);

            $table->foreignId('initiated_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();

            $table->json('summary')->nullable();

            $table->timestamp('cutoff_at')->nullable();

            $table->timestamp('snapshot_started_at')
                ->nullable();

            $table->string('engine_version', 30)
                ->nullable();

            $table->string('scope', 80)
                ->nullable();

            $table->unsignedBigInteger(
                'not_evaluated_checks'
            )->default(0);

            $table->json('snapshot_metadata')
                ->nullable();

            $table->timestamps();

            $table->index(['as_of_date', 'status']);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_reconciliation_runs');
    }
};
