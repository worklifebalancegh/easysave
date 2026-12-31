<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('recorded_by_staff_id')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Dropping this column would erase attribution on already recorded claims.
        if (\Illuminate\Support\Facades\DB::table('payments')->whereNotNull('recorded_by_staff_id')->exists()) {
            throw new \RuntimeException('Cannot roll back staff payment attribution after staff-recorded claims exist.');
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recorded_by_staff_id');
        });
    }
};
