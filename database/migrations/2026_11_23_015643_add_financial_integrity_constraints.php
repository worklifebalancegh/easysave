<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        //
        DB::statement("
            ALTER TABLE ledger_entries
            ADD CONSTRAINT chk_ledger_positive_amount
            CHECK (amount > 0)
        ");

        DB::statement("
            ALTER TABLE customer_ledger_entries
            ADD CONSTRAINT chk_customer_ledger_positive_amount
            CHECK (amount > 0)
        ");

        DB::statement("
            ALTER TABLE ledger_transactions
            ADD UNIQUE KEY uq_ledger_reversal_of (reversal_of_id)
        ");

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
        DB::statement("
            ALTER TABLE ledger_transactions
            DROP INDEX uq_ledger_reversal_of
        ");

        DB::statement("
            ALTER TABLE customer_ledger_entries
            DROP CHECK chk_customer_ledger_positive_amount
        ");

        DB::statement("
            ALTER TABLE ledger_entries
            DROP CHECK chk_ledger_positive_amount
        ");

    }
};
