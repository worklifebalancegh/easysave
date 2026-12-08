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
        Schema::create('external_financial_account_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_financial_account_id')
                ->constrained(
                    'external_financial_accounts',
                    indexName: 'efar_account_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('reviewed_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->enum('decision', [
                'verified',
                'rejected',
                'suspended',
                'reactivated',
                'closed',
            ]);

            $table->text('notes');

            $table->json('evidence')->nullable();

            $table->timestamp('created_at')->useCurrent();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('external_financial_account_reviews');
    }
};
