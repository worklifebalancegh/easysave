<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'savings_payout_postings',
            function (Blueprint $table) {

                $table->id();

                $table->foreignId('savings_payout_request_id')
                    ->constrained('savings_payout_requests')
                    ->restrictOnDelete();

                $table->foreignId('ledger_transaction_id')
                    ->unique()
                    ->constrained('ledger_transactions')
                    ->restrictOnDelete();

                $table->string('posting_type', 40);

                $table->string('currency', 3)
                    ->default('GHS');

                $table->decimal('amount', 15, 2);

                $table->foreignId('posted_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('posted_at');

                $table->unique(
                    [
                        'savings_payout_request_id',
                        'posting_type',
                    ],
                    'spp_request_type_unique'
                );

                $table->index(
                    ['posting_type', 'posted_at'],
                    'spp_type_date_index'
                );

            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('savings_payout_postings');
    }
};
