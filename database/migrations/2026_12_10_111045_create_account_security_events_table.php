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
        Schema::create('account_security_events', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('event', 80);

            $table->string('ip_address', 45)
                ->nullable();

            $table->string('user_agent', 1000)
                ->nullable();

            $table->timestamp('occurred_at');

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
        Schema::dropIfExists('account_security_events');
    }
};
