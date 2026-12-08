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
        Schema::create('kyc_reviews', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_profile_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('reviewed_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->uuid('submission_id');

            $table->string('previous_status', 30);
            $table->string('new_status', 30);
            $table->text('reason')->nullable();

            $table->timestamps();

            $table->index([
                'customer_profile_id',
                'created_at',
            ]);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kyc_reviews');
    }
};
