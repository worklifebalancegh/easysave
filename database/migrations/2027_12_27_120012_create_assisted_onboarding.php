<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('onboarded_by_staff_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::create('assisted_savings_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('prepared_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('savings_product_id')->constrained()->restrictOnDelete();
            $table->foreignId('savings_product_agreement_id');
            $table->foreign('savings_product_agreement_id', 'assisted_enroll_agreement_fk')
                ->references('id')->on('savings_product_agreements')->restrictOnDelete();
            $table->unsignedInteger('product_version');
            $table->string('agreement_hash', 64);
            $table->string('schedule_hash', 64);
            $table->string('name', 150)->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('target_amount', 15, 2);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 30)->default('awaiting_acceptance');
            $table->unsignedTinyInteger('active_slot')->nullable()->default(1);
            $table->foreignId('savings_challenge_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'savings_product_id', 'active_slot'], 'assisted_enrollment_one_open_product');
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        if (DB::table('assisted_savings_enrollments')->exists()
            || DB::table('users')->whereNotNull('onboarded_by_staff_id')->exists()) {
            throw new \RuntimeException('Cannot roll back after assisted onboarding records have been created.');
        }
        Schema::dropIfExists('assisted_savings_enrollments');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('onboarded_by_staff_id');
        });
    }
};
