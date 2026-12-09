<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'beneficiary_nominations',
            function (Blueprint $table) {

                $table->id();

                $table->uuid('reference')->unique();

                $table->foreignId('user_id')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->unsignedInteger('version');

                $table->string('type', 20)
                    ->default('nomination');

                $table->string('declaration_version', 20);

                $table->text('declaration_text');

                $table->timestamp('accepted_at');

                $table->timestamps();

                $table->unique([
                    'user_id',
                    'version',
                ]);
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'beneficiary_nominations'
        );
    }
};
