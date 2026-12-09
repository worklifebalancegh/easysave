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
        Schema::table('customer_profiles', function (Blueprint $table) {
            //
            $table->string('next_of_kin_relationship', 50)
                ->nullable();

            $table->text('next_of_kin_address')
                ->nullable();

            $table->timestamp('next_of_kin_updated_at')
                ->nullable();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_profiles', function (Blueprint $table) {
            //
            $table->dropColumn([
               'next_of_kin_relationship',
               'next_of_kin_address',
               'next_of_kin_updated_at',
            ]);

        });
    }
};
