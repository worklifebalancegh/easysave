<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sms_reminder_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
            $table->string('phone_hash', 64);
            $table->unsignedInteger('preference_version');
            $table->timestamp('confirmed_at');
            $table->index(['user_id', 'id']);
        });
        Schema::create('sms_reminder_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('mode', 20);
            $table->boolean('dry_run');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('sms_reminder_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('batch_id')->constrained('sms_reminder_batches')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('phone_hash', 64);
            $table->string('phone_last_four', 4);
            $table->unsignedBigInteger('contact_id');
            $table->decimal('amount', 18, 2);
            $table->string('status', 24)->default('draft');
            $table->string('provider_ref', 150)->nullable();
            $table->string('detail', 160)->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamps();
            $table->unique(['batch_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_reminder_recipients');
        Schema::dropIfExists('sms_reminder_batches');
        Schema::dropIfExists('sms_reminder_contacts');
    }
};
