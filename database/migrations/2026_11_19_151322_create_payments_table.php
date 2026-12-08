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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('savings_challenge_id')
                ->constrained()->restrictOnDelete();
            $table->foreignId('payment_destination_id')
                ->constrained()->restrictOnDelete();

            $table->string('payment_code', 40)->unique();
            $table->string('method', 30)->default('manual_momo');

            $table->decimal('amount', 15, 2);
            $table->string('currency', 3)->default('GHS');
            $table->string('provider', 30);
            $table->string('sender_phone', 20);
            $table->string('transaction_reference', 120);
            $table->timestamp('customer_paid_at')->nullable();

            $table->string('status', 25)->default('pending');
            $table->text('customer_note')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')
                ->nullable()->constrained('users')->restrictOnDelete();

            $table->string('verification_source', 100)->nullable();
            $table->string('verification_reference', 120)->nullable();

            $table->timestamps();

            $table->unique(
                ['payment_destination_id', 'transaction_reference'],
                'payments_destination_reference_unique'
            );

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
