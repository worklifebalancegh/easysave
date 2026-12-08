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
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('payment_destination_id')
                ->constrained()->restrictOnDelete();

            $table->foreignId('wallet_statement_batch_id')
                ->constrained()->restrictOnDelete();

            $table->string('provider_transaction_id', 120);
            $table->string('transaction_reference', 120)->nullable();

            $table->string('transaction_type', 20)->default('credit');
            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('GHS');

            $table->string('sender_phone', 20)->nullable();
            $table->timestamp('transacted_at');

            $table->string('status', 25)->default('unverified');

            $table->foreignId('recorded_by')
                ->constrained('users')->restrictOnDelete();

            $table->foreignId('verified_by')
                ->nullable()->constrained('users')->restrictOnDelete();

            $table->timestamp('verified_at')->nullable();

            $table->timestamps();

            $table->unique([
                'payment_destination_id',
                'provider_transaction_id',
            ], 'wallet_transaction_provider_unique');

            $table->index(['status', 'transacted_at']);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
