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
        Schema::create('customer_profiles', function (Blueprint $table) {
             $table->id();
             // Relationship with the existing users table
             $table->foreignId('user_id')
                 ->unique()
                 ->constrained('users')
                 ->restrictOnDelete();

             // Personal information
             $table->date('date_of_birth')->nullable();
             $table->string('gender', 30)->nullable();
             $table->string('occupation', 150)->nullable();

             // Residential information
             $table->text('residential_address')->nullable();
             $table->string('digital_address', 100)->nullable();
             $table->string('city', 100)->nullable();
             $table->string('region', 100)->nullable();

             // Emergency contact
             $table->string('emergency_contact_name', 150)->nullable();
             $table->string('emergency_contact_phone', 20)->nullable();

             // Optional identity information
             // Store encrypted through the Eloquent model cast.
             $table->text('ghana_card_number')->nullable();

             // KYC management
             $table->string('kyc_status', 30)->default('unverified');
             $table->timestamp('kyc_submitted_at')->nullable();
             $table->timestamp('kyc_verified_at')->nullable();

             $table->foreignId('kyc_verified_by')
                 ->nullable()
                 ->constrained('users')
                 ->nullOnDelete();

             $table->text('kyc_rejection_reason')->nullable();

             $table->uuid('kyc_submission_id')->nullable()->index();
             $table->timestamp('kyc_consented_at')->nullable();

             // Profile image
             $table->string('profile_image')->nullable();
             $table->string('profile_image_urlid')->nullable();

             $table->timestamps();

             $table->index('kyc_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_profiles');
    }
};
