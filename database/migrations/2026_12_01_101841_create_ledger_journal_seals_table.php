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
        Schema::create('ledger_journal_seals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ledger_transaction_id')
                    ->unique()
                    ->constrained('ledger_transactions')
                    ->restrictOnDelete();

                $table->unsignedInteger('entry_count');

                $table->unsignedInteger(
                    'customer_entry_count'
                );

                $table->decimal('total_debits', 24, 2);

                $table->decimal('total_credits', 24, 2);

                $table->char('integrity_hash', 64);

                $table->unsignedSmallInteger(
                    'hash_version'
                )->default(1);

                $table->foreignId('sealed_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('sealed_at');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ledger_journal_seals');
    }
};
