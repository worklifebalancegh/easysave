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
        Schema::create('external_match_corrections', function (Blueprint $table) {
            $table->id();
            $table->uuid('correction_reference')->unique();

                $table->foreignId('external_transaction_match_id')
                    ->constrained(
                        'external_transaction_matches',
                        indexName: 'emc_match_fk'
                    )
                    ->restrictOnDelete();

                $table->enum('status', [
                    'pending',
                    'approved',
                    'rejected',
                ])->default('pending');

                $table->text('reason');

                $table->foreignId('proposed_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('proposed_at');

                $table->foreignId('reviewed_by')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('reviewed_at')->nullable();

                $table->text('review_notes')->nullable();

                $table->unsignedBigInteger('reserved_match_id')
                    ->nullable()
                    ->storedAs("
                        CASE
                            WHEN status IN ('pending', 'approved')
                            THEN external_transaction_match_id
                            ELSE NULL
                        END
                    ");

                $table->unique(
                    'reserved_match_id',
                    'emc_reserved_match_unique'
                );

                $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_match_corrections');
    }
};
