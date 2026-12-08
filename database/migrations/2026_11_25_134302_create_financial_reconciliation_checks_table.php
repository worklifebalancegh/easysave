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
        Schema::create('financial_reconciliation_checks', function (Blueprint $table) {
            $table->id();

            $table->foreignId(
                    'financial_reconciliation_run_id'
                )->constrained(
                    'financial_reconciliation_runs',
                    indexName: 'frc_run_fk'
                )->restrictOnDelete();

                $table->string('check_code', 100);
                $table->unsignedSmallInteger('check_version')
                    ->default(1);

                $table->string('reference_type', 80);
                $table->unsignedBigInteger('reference_id');

                $table->char('check_key', 64);

                $table->enum('result', [
                    'passed',
                    'failed',
                    'not_evaluated',
                ]);

                $table->string('severity', 20)
                    ->default('high');

                $table->text('description');

                $table->decimal('expected_amount', 24, 2)
                    ->nullable();

                $table->decimal('actual_amount', 24, 2)
                    ->nullable();

                $table->char('currency', 3)
                    ->default('GHS');

                $table->json('evidence')->nullable();

                $table->timestamp('checked_at');

                $table->unique(
                    [
                        'financial_reconciliation_run_id',
                        'check_key',
                    ],
                    'frc_run_check_unique'
                );

                $table->index(
                    ['check_key', 'result'],
                    'frc_key_result_idx'
                );

                $table->index(
                    ['reference_type', 'reference_id'],
                    'frc_reference_idx'
                );

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_reconciliation_checks');
    }
};
