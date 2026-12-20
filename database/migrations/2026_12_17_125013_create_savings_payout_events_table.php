<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('savings_payout_events',
            function (Blueprint $table) {

                $table->id();

                $table->foreignId(
                    'savings_payout_request_id'
                )
                    ->constrained(
                        'savings_payout_requests',
                        indexName: 'spe_request_fk'
                    )
                    ->restrictOnDelete();

                $table->foreignId('actor_id')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->string('event', 80);

                $table->string('previous_status', 30)
                    ->nullable();

                $table->string('new_status', 30);

                $table->json('metadata')->nullable();

                $table->timestamp('occurred_at');

                $table->index(
                    [
                        'savings_payout_request_id',
                        'occurred_at',
                    ],
                    'spe_request_date_index'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_payout_events');
    }
};
