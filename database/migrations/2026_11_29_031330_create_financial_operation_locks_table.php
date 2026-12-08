<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'financial_operation_locks',
            function (Blueprint $table) {

                $table->string('name', 100)->primary();
            }
        );

        DB::table('financial_operation_locks')->insert([
            [
                'name' => 'external_account_registration',
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'financial_operation_locks'
        );
    }
};
