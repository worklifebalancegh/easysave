<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_payout_requests',
            function (Blueprint $table) {

                $table->id();

                $table->string('reference', 60)->unique();

                $table->uuid('request_token')->unique();

                $table->foreignId('user_id')
                    ->constrained()
                    ->restrictOnDelete();

                $table->foreignId('savings_challenge_id')
                    ->constrained()
                    ->restrictOnDelete();

                $table->foreignId('customer_payout_account_id')
                    ->constrained()
                    ->restrictOnDelete();

                $table->foreignId(
                    'savings_challenge_maturity_id'
                )
                    ->constrained(
                        'savings_challenge_maturities',
                        indexName: 'spr_maturity_fk'
                    )
                    ->restrictOnDelete();

                $table->string('type', 30)
                    ->default('maturity');

                $table->string('currency', 3)
                    ->default('GHS');

                $table->decimal('gross_amount', 15, 2);

                $table->decimal('deduction_amount', 15, 2)
                    ->default(0);

                $table->decimal('net_amount', 15, 2);

                $table->longText('payout_account_snapshot');

                $table->json('eligibility_snapshot');

                $table->string('status', 30)
                    ->default('requested');

                $table->unsignedTinyInteger('active_slot')
                    ->nullable()
                    ->default(1);

                $table->timestamp('authorized_at')
                    ->nullable();;

                $table->timestamp('requested_at')
                    ->nullable();;

                $table->timestamp('cancelled_at')
                    ->nullable();

                $table->timestamp('settled_at')
                    ->nullable();

                $table->timestamps();

                $table->unique(
                    ['savings_challenge_id', 'active_slot'],
                    'spr_challenge_active_unique'
                );

                $table->index(['user_id', 'status']);

                $table->index(['status', 'requested_at']);
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_payout_requests');
    }
};
