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
        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 120)->unique();
            $table->foreignId('payment_id')
                ->unique()->constrained()->restrictOnDelete();
            $table->string('description');
            $table->timestamp('posted_at');

            $table->string('transaction_type', 40)
                ->default('contribution');

            $table->foreignId('reversal_of_id')
                ->nullable()
                ->constrained('ledger_transactions')
                ->restrictOnDelete();

            $table->foreignId('posted_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->json('metadata')->nullable();

            $table->index('transaction_type');
            $table->index('reversal_of_id');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ledger_transactions');
    }
};
