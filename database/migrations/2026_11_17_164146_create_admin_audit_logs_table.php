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
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('actor_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('subject_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('action', 100);
            $table->string('entity_type', 100);
            $table->unsignedBigInteger('entity_id');

            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            $table->string('request_id', 36)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();

            $table->index(['subject_user_id', 'created_at']);
            $table->index(['action', 'created_at']);
            
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
