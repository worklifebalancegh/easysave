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
        Schema::create('contribution_account_attributions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ledger_transaction_id')
                ->unique('caa_ledger_tx_id_unique')
                ->constrained(
                    'ledger_transactions',
                    indexName: 'caa_ledger_tx_id_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('payment_id')
                ->unique('caa_payment_id_unique')
                ->constrained(
                    'payments',
                    indexName: 'caa_payment_id_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('external_financial_account_id')
                ->constrained(
                    'external_financial_accounts',
                    indexName: 'caa_ext_fin_acct_id_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('payment_destination_id')
                ->constrained(
                    'payment_destinations',
                    indexName: 'caa_pay_dest_id_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('ledger_account_id')
                ->constrained(
                    'ledger_accounts',
                    indexName: 'caa_ledger_acct_id_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('wallet_transaction_id')
                ->unique('caa_wallet_tx_id_unique')
                ->constrained(
                    'wallet_transactions',
                    indexName: 'caa_wallet_tx_id_fk'
                )
                ->restrictOnDelete();

            $table->string('account_code', 50);

            $table->string('ledger_account_code', 60);

            $table->string('provider', 80);

            $table->string('currency', 3);

            $table->decimal('amount', 15, 2);

            $table->string('attribution_source', 30)
                ->default('original_posting');

            $table->timestamp('posted_at');

            $table->timestamp('created_at')
                ->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contribution_account_attributions');
    }
};
