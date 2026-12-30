<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('financial_operation_locks')->insert(['name' => 'payout_integrity']);
    }

    public function down(): void
    {
        DB::table('financial_operation_locks')->where('name', 'payout_integrity')->delete();
    }
};
