<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'savings_challenge_maturities',
            function (Blueprint $table) {

                $table->id();

                $table->foreignId('savings_challenge_id')
                    ->unique()
                    ->constrained()
                    ->restrictOnDelete();

                $table->foreignId(
                    'savings_challenge_acceptance_id'
                )
                    ->constrained(
                        'savings_challenge_acceptances',
                        indexName: 'scm_acceptance_fk'
                    )
                    ->restrictOnDelete();

                $table->date('maturity_date')->index();

                $table->string('agreement_hash', 64);

                $table->text('contract_reference');

                $table->foreignId('recorded_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->foreignId('confirmed_by')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('confirmed_at')
                    ->nullable();

                $table->timestamps();
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'savings_challenge_maturities'
        );
    }
};
