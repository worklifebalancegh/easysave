<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {

            $table->id();

            $table->string('ticket_number', 40)->unique();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('assigned_to')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('payment_id')
                ->nullable()
                ->constrained('payments')
                ->restrictOnDelete();

            $table->foreignId('savings_challenge_id')
                ->nullable()
                ->constrained('savings_challenges')
                ->restrictOnDelete();

            $table->string('category', 30);

            $table->string('priority', 20)
                ->default('normal');

            $table->string('status', 30)
                ->default('open');

            $table->string('subject', 180);

            $table->timestamp('last_message_at');

            $table->timestamp('first_response_at')
                ->nullable();

            $table->timestamp('resolved_at')
                ->nullable();

            $table->timestamp('closed_at')
                ->nullable();

            $table->timestamps();

            $table->index(['user_id', 'status']);

            $table->index(['status', 'priority']);

            $table->index(['assigned_to', 'status']);

            $table->index('last_message_at');
        });

        Schema::create('support_messages', function (Blueprint $table) {

            $table->id();

            $table->foreignId('support_ticket_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('sender_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('sender_type', 20);

            $table->text('message');

            $table->timestamp('created_at');

            $table->index([
                'support_ticket_id',
                'created_at',
            ]);
        });

        Schema::create('support_attachments', function (Blueprint $table) {

            $table->id();

            $table->foreignId('support_message_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('original_name', 255);

            $table->string('storage_disk', 40);

            $table->string('storage_path', 500);

            $table->string('mime_type', 100);

            $table->unsignedBigInteger('file_size');

            $table->string('sha256', 64);

            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_attachments');

        Schema::dropIfExists('support_messages');

        Schema::dropIfExists('support_tickets');
    }
};
