<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('staff_access_version')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('staff_access_version')->exists()) {
            throw new RuntimeException('Managed staff exist. Do not remove staff session protection; restore a coordinated backup instead.');
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('staff_access_version'));
    }
};
