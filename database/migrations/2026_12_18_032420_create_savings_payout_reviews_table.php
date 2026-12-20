<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'savings_payout_reviews',
            function (Blueprint $table) {

                $table->id();

                $table->foreignId(
                    'savings_payout_request_id'
                )
                    ->constrained(
                        'savings_payout_requests',
                        indexName: 'sprv_request_fk'
                    )
                    ->restrictOnDelete();

                $table->foreignId('officer_id')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->unsignedInteger('review_round');

                $table->string('decision', 40);

                $table->json('checklist')->nullable();

                $table->json('assessment_snapshot')
                    ->nullable();

                $table->text('remarks');

                $table->timestamp('reviewed_at');

                $table->unique([
                    'savings_payout_request_id',
                    'review_round',
                    'decision',
                ], 'sprv_round_decision_unique');

                $table->index([
                    'officer_id',
                    'reviewed_at',
                ]);
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'savings_payout_reviews'
        );
    }
};
