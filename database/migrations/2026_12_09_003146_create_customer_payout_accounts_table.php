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
        Schema::create('customer_payout_accounts', function (Blueprint $table) {
            $table->id();

            $table->uuid('reference')->unique();
            
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->enum('account_type', [
                'mobile_money',
                'bank',
            ]);

            $table->string('provider_code', 50);

            // Encrypted account information.
            $table->text('account_holder_name');

            $table->text('account_identifier');

            $table->text('branch_name')->nullable();

            $table->char('account_fingerprint', 64);

            $table->string('masked_identifier', 30);

            $table->char('currency', 3)
                ->default('GHS');

            $table->enum('status', [
                'pending',
                'verified',
                'rejected',
                'deactivated',
            ])->default('pending');

            $table->boolean('is_default')
                ->default(false);

            $table->timestamp('ownership_confirmed_at');

            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('verified_at')
                ->nullable();

            $table->timestamp('deactivated_at')
                ->nullable();

            $table->timestamps();

            $table->index([
                'user_id',
                'status',
            ]);

            $table->index([
                'user_id',
                'account_fingerprint',
            ]);

            $table->index([
                'status',
                'created_at',
            ]);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_payout_accounts');
    }
};
