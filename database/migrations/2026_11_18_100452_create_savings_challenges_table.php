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
        Schema::create('savings_challenges', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('savings_product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('challenge_code', 40)->unique();
            $table->string('name')->nullable();

            $table->json('product_snapshot');

            $table->decimal('base_amount', 15, 2);
            $table->decimal('target_amount', 15, 2);
            $table->decimal('total_contributed', 15, 2)->default(0);

            $table->date('start_date');
            $table->date('end_date');

            $table->string('status', 25)->default('pending');

            $table->foreignId('enrollment_approved_by')
                 ->nullable()
                 ->constrained('users')
                 ->restrictOnDelete();

            $table->timestamp('enrollment_approved_at')->nullable();
            $table->timestamp('first_contribution_at')->nullable();

            $table->timestamp('activated_at')->nullable();
            $table->timestamp('fully_funded_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->foreignId('activated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('activation_reviewed_at')->nullable();
            $table->text('activation_rejection_reason')->nullable();

            $table->string('schedule_hash', 64)->nullable();


            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(
                ['status', 'fully_funded_at'],
                'challenge_funding_status_idx'
            );

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('savings_challenges');
    }
};
