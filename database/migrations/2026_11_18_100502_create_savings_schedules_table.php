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
        Schema::create('savings_schedules', function (Blueprint $table) {
            $table->id();

            $table->foreignId('savings_challenge_id')
                ->constrained()
                ->restrictOnDelete();

            $table->unsignedSmallInteger('period_number');
            $table->date('due_date');

            $table->decimal('expected_amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);

            $table->string('status', 20)->default('pending');
            $table->timestamp('paid_at')->nullable();

            $table->timestamps();

            $table->unique([
                'savings_challenge_id',
                'period_number',
            ]);

            $table->index(['due_date', 'status']);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('savings_schedules');
    }
};
