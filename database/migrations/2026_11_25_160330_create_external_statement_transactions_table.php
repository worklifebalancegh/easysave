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
        Schema::create('external_statement_transactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('external_statement_id')
                ->constrained()
                ->restrictOnDelete();

            // Custom short foreign key name (35 chars)
            $table->foreignId('external_financial_account_id')
                ->constrained(
                    table: 'external_financial_accounts',
                    indexName: 'est_ext_fin_acc_id_fk'
                )
                ->restrictOnDelete();

            $table->unsignedInteger('line_number');

            $table->string('provider_transaction_id', 150);
            $table->char('transaction_key', 64);

            $table->dateTime('transaction_at');
            $table->dateTime('value_at')->nullable();

            $table->enum('direction', [
                'credit',
                'debit',
            ]);

            $table->enum('transaction_type', [
                'customer_deposit',
                'customer_payout',
                'settlement',
                'provider_fee',
                'reversal',
                'interest',
                'unknown',
            ])->default('unknown');

            $table->decimal('amount', 15, 2);

            $table->decimal('running_balance', 24, 2)
                ->nullable();

            $table->char('currency', 3)->default('GHS');

            $table->string('description', 500)->nullable();

            $table->foreignId('wallet_transaction_id')
                ->nullable()
                ->unique()
                ->constrained('wallet_transactions')
                ->restrictOnDelete();

            $table->timestamp('created_at')->useCurrent();

            $table->unique(
                ['external_statement_id', 'line_number'],
                'est_statement_line_unique'
            );

            $table->unique(
                [
                    'external_financial_account_id',
                    'transaction_key',
                ],
                'est_account_transaction_unique'
            );

            $table->index(
                ['external_financial_account_id', 'transaction_at'],
                'est_account_date_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_statement_transactions');
    }
};
