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
        Schema::create('effective_external_transaction_matches', function (Blueprint $table) {
            $table->id();

            $table->foreignId('external_transaction_match_id')
                ->unique('eetm_match_id_unique')
                ->constrained(
                    'external_transaction_matches',
                    indexName: 'eetm_match_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('external_statement_transaction_id')
                ->unique('eetm_stmt_tx_id_unique')
                ->constrained(
                    'external_statement_transactions',
                    indexName: 'eetm_transaction_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('ledger_entry_id')
                ->unique('eetm_ledger_entry_id_unique')
                ->constrained('ledger_entries')
                ->restrictOnDelete();

            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('effective_external_transaction_matches');
    }
};
