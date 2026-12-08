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
        Schema::create('external_match_proposals', function (Blueprint $table) {
            $table->id();
            $table->uuid('proposal_reference')->unique();

                $table->foreignId(
                    'external_statement_transaction_id'
                )->constrained(
                    'external_statement_transactions',
                    indexName: 'emp_transaction_fk'
                )->restrictOnDelete();

                $table->foreignId('ledger_entry_id')
                    ->constrained('ledger_entries')
                    ->restrictOnDelete();

                $table->decimal('proposed_amount', 15, 2);

                $table->enum('status', [
                    'pending',
                    'approved',
                    'rejected',
                    'cancelled',
                ])->default('pending');

                $table->foreignId('proposed_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->text('proposal_notes');

                $table->timestamp('proposed_at');

                $table->foreignId('reviewed_by')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->text('review_notes')->nullable();

                $table->timestamp('reviewed_at')->nullable();

                $table->foreignId('external_transaction_match_id')
                    ->nullable()
                    ->unique()
                    ->constrained(
                        'external_transaction_matches',
                        indexName: 'emp_final_match_fk'
                    )
                    ->restrictOnDelete();

                $table->json('evidence_snapshot')->nullable();

                // Only pending proposals reserve a transaction.
                $table->unsignedBigInteger('pending_transaction_id')
                    ->nullable()
                    ->storedAs(
                        "CASE WHEN status = 'pending'
                        THEN external_statement_transaction_id
                        ELSE NULL END"
                    );

                $table->unsignedBigInteger('pending_ledger_entry_id')
                    ->nullable()
                    ->storedAs(
                        "CASE WHEN status = 'pending'
                        THEN ledger_entry_id
                        ELSE NULL END"
                    );

                $table->unique(
                    'pending_transaction_id',
                    'emp_pending_transaction_unique'
                );

                $table->unique(
                    'pending_ledger_entry_id',
                    'emp_pending_entry_unique'
                );

                $table->timestamps();

                $table->index(['status', 'proposed_at']);
                
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_match_proposals');
    }
};
