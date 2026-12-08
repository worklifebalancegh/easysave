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
        Schema::create('external_statement_reviews', function (Blueprint $table) {
            $table->id();

            $table->foreignId('external_statement_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('reviewed_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->enum('decision', [
                'verified',
                'rejected',
            ]);

            $table->text('notes');
            $table->json('validation_results')->nullable();

            $table->timestamp('created_at')->useCurrent();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_statement_reviews');
    }
};
