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
        Schema::create('wallet_transaction_reviews', function (Blueprint $table) {
            $table->id();


            $table->foreignId('wallet_transaction_id')
                ->constrained()->restrictOnDelete();

            $table->foreignId('reviewed_by')
                ->constrained('users')->restrictOnDelete();

            $table->string('decision', 20);
            $table->text('verification_note');

            $table->foreignId('wallet_statement_batch_id')
                ->nullable()
                ->constrained()
                ->restrictOnDelete();

            $table->string('statement_file_sha256', 64)->nullable();
            $table->string('provider_transaction_id', 120)->nullable();
            $table->string('source_locator', 200)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_transaction_reviews');
    }
};
