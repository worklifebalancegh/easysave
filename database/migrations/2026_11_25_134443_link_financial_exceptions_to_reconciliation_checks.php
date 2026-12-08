<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'financial_reconciliation_exceptions',
            function (Blueprint $table) {
                $table->foreignId(
                    'financial_reconciliation_check_id'
                )->nullable()
                    ->constrained(
                        'financial_reconciliation_checks',
                        indexName: 'fre_check_fk'
                    )->restrictOnDelete();

                $table->foreignId('confirming_check_id')
                    ->nullable()
                    ->constrained(
                        'financial_reconciliation_checks',
                        indexName: 'fre_confirming_check_fk'
                    )->restrictOnDelete();

                $table->unique(
                    'financial_reconciliation_check_id',
                    'fre_original_check_unique'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'financial_reconciliation_exceptions',
            function (Blueprint $table) {
                $table->dropForeign('fre_check_fk');
                $table->dropForeign('fre_confirming_check_fk');
                $table->dropUnique('fre_original_check_unique');

                $table->dropColumn([
                    'financial_reconciliation_check_id',
                    'confirming_check_id',
                ]);
            }
        );
    }
};
