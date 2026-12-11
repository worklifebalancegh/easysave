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
        Schema::create('communication_consent_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->unsignedInteger(
                'preference_version'
            );

            $table->json('previous_settings')
                ->nullable();

            $table->json('new_settings');

            $table->string(
                'consent_version',
                30
            );

            $table->text('consent_text');

            $table->string('source', 40);

            $table->string('ip_address', 45)
                ->nullable();

            $table->string('user_agent', 1000)
                ->nullable();

            $table->timestamp('occurred_at');

            $table->unique([
                'user_id',
                'preference_version',
            ]);

            $table->index([
                'user_id',
                'occurred_at',
            ]);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('communication_consent_events');
    }
};
