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
        Schema::create('payment_destination_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_destination_id')
                ->constrained()->restrictOnDelete();

            $table->foreignId('changed_by')
                ->constrained('users')->restrictOnDelete();

            $table->string('action', 40);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_destination_changes');
    }
};
