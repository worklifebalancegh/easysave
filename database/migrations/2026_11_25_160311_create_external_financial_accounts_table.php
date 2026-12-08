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
        Schema::create('external_financial_accounts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ledger_account_id')
                ->unique()
                ->constrained('ledger_accounts')
                ->restrictOnDelete();

            $table->foreignId('payment_destination_id')
                ->nullable()
                ->unique()
                ->constrained('payment_destinations')
                ->restrictOnDelete();

            $table->string('account_code', 50)->unique();
            $table->string('account_name');
            $table->enum('account_type', ['mobile_money', 'bank']);

            $table->string('provider', 80);
            $table->string('account_identifier_masked', 80);
            $table->char('account_identifier_hash', 64);

            $table->char('currency', 3)->default('GHS');

            $table->enum('status', [
                'pending',
                'active',
                'suspended',
                'closed',
            ])->default('pending');

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('verified_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['provider', 'account_identifier_hash'],
                'efa_provider_account_unique'
            );

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_financial_accounts');
    }
};
