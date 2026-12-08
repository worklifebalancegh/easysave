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
        Schema::create('contribution_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')
            ->constrained()->restrictOnDelete();

            $table->foreignId('savings_schedule_id')
                ->constrained()->restrictOnDelete();

            $table->decimal('amount', 15, 2);
            $table->timestamps();

            $table->unique([
                'payment_id',
                'savings_schedule_id',
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contribution_allocations');
    }
};
