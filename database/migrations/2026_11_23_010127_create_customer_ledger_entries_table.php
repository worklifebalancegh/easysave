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
        Schema::create('customer_ledger_entries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ledger_transaction_id')
                ->constrained('ledger_transactions')
                ->restrictOnDelete();

            $table->foreignId('ledger_entry_id')
                ->unique()
                ->constrained('ledger_entries')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('savings_challenge_id')
                ->constrained('savings_challenges')
                ->restrictOnDelete();

            $table->string('entry_type', 30);

            // 'credit' increases the customer savings liability.
            // 'debit' decreases the customer savings liability.
            $table->enum('side', ['debit', 'credit']);

            $table->decimal('amount', 15, 2);

            $table->timestamp('posted_at');

            $table->timestamps();

            $table->index([
                'user_id',
                'savings_challenge_id',
                'posted_at',
              ], 'customer_ledger_lookup_idx');
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_ledger_entries');
    }
};
