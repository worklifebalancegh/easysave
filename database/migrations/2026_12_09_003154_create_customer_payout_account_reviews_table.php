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
        Schema::create('customer_payout_account_reviews', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_payout_account_id')
                ->constrained(
                    'customer_payout_accounts',
                    indexName: 'cpar_payout_acct_id_fk'
                )
                ->restrictOnDelete();

            $table->foreignId('reviewed_by')
                ->constrained(
                    'users',
                    indexName: 'cpar_reviewed_by_fk'
                )
                ->restrictOnDelete();

            $table->enum('decision', [
                'verified',
                'rejected',
            ]);

            $table->string(
                'verification_method',
                60
            )->nullable();

            $table->text('evidence_reference')
                ->nullable();

            $table->text('notes');

            $table->timestamp('created_at')
                ->useCurrent();

            $table->unique(
                'customer_payout_account_id',
                'payout_account_review_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_payout_account_reviews');
    }
};
