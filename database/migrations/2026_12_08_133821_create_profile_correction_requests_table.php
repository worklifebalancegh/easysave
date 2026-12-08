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
        Schema::create('profile_correction_requests', function (Blueprint $table) {
            $table->id();

            $table->uuid('reference')->unique();

            $table->foreignId('user_id')
               ->constrained('users')
               ->restrictOnDelete();

            $table->foreignId('customer_profile_id')
               ->constrained('customer_profiles')
               ->restrictOnDelete();

            $table->string('field', 60);

            // Encrypted through Eloquent.
            $table->text('current_value')->nullable();
            $table->text('proposed_value');
            $table->text('reason');

            $table->string('status', 20)
               ->default('pending');

            $table->string('previous_kyc_status', 30);

            $table->uuid('previous_kyc_submission_id')
               ->nullable();

            $table->boolean('requires_reverification')
               ->default(true);

            $table->foreignId('reviewed_by')
               ->nullable()
               ->constrained('users')
               ->restrictOnDelete();

            $table->text('review_notes')->nullable();

            $table->timestamp('reviewed_at')->nullable();

            $table->timestamp('applied_at')->nullable();

            $table->timestamps();

            $table->index([
               'user_id',
               'status',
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
        Schema::dropIfExists('profile_correction_requests');
    }
};
