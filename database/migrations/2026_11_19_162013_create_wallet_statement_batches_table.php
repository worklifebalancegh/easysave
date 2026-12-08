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
        Schema::create('wallet_statement_batches', function (Blueprint $table) {
            $table->id();
            
            $table->foreignId('payment_destination_id')
              ->constrained()->restrictOnDelete();

            $table->string('statement_reference', 120);
            $table->string('source_type', 30);
            $table->string('file_path')->nullable();
            $table->string('file_sha256', 64)->nullable();

            $table->date('period_start');
            $table->date('period_end');

            $table->foreignId('created_by')
                ->constrained('users')->restrictOnDelete();

            $table->timestamp('created_at')->useCurrent();

            $table->unique([
                'payment_destination_id',
                'statement_reference',
            ], 'wallet_batch_destination_reference_unique');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_statement_batches');
    }
};
