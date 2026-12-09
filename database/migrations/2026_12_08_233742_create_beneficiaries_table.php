<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'beneficiaries',
            function (Blueprint $table) {

                $table->id();

                $table->foreignId('beneficiary_nomination_id')
                    ->constrained('beneficiary_nominations')
                    ->restrictOnDelete();

                // Personal information encrypted by Eloquent.
                $table->text('full_name');

                $table->string('relationship', 50);

                $table->text('phone_number');

                $table->text('date_of_birth')
                    ->nullable();

                $table->text('residential_address')
                    ->nullable();

                $table->unsignedTinyInteger(
                    'allocation_percentage'
                );

                $table->timestamps();
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiaries');
    }
};
