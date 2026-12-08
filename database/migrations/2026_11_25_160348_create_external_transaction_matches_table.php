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
        Schema::create('external_transaction_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId(
                'external_statement_transaction_id'
            )->unique('etm_stmt_tx_id_unique')
                ->constrained(
                    'external_statement_transactions',
                    indexName: 'etm_transaction_fk'
                )->restrictOnDelete();

            $table->foreignId('ledger_entry_id')
                ->unique()
                ->constrained('ledger_entries')
                ->restrictOnDelete();

            $table->decimal('matched_amount', 15, 2);

            $table->foreignId('matched_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('verified_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->text('matching_evidence');

            $table->timestamp('matched_at')->useCurrent();
            $table->timestamp('verified_at')->nullable();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_transaction_matches');
    }
};
