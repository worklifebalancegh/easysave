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
        Schema::create('external_statements', function (Blueprint $table) {
            $table->id();

            $table->foreignId('external_financial_account_id')
                ->constrained()
                ->restrictOnDelete();

            $table->uuid('statement_reference')->unique();

            $table->string('provider_statement_reference', 150)
                ->nullable();

            // Half-open reporting interval: [start, end)
            $table->dateTime('period_start_at');
            $table->dateTime('period_end_at');

            $table->decimal('opening_balance', 24, 2);
            $table->decimal('closing_balance', 24, 2);
            $table->decimal('total_credits', 24, 2);
            $table->decimal('total_debits', 24, 2);

            $table->unsignedInteger('transaction_count');

            $table->char('currency', 3)->default('GHS');

            $table->string('source_disk', 50);
            $table->string('source_path', 500);
            $table->char('source_hash', 64);

            $table->string('parser_version', 30);

            $table->enum('status', [
                'draft',
                'pending_verification',
                'verified',
                'rejected',
            ])->default('draft');

            $table->foreignId('imported_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['external_financial_account_id', 'source_hash'],
                'es_account_source_unique'
            );

            $table->index(
                [
                    'external_financial_account_id',
                    'period_start_at',
                    'period_end_at',
                ],
                'es_account_period_idx'
            );

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_statements');
    }
};
