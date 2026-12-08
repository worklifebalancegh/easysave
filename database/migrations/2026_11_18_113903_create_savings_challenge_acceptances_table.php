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
        Schema::create('savings_challenge_acceptances', function (Blueprint $table) {
            $table->id();

            $table->foreignId('savings_challenge_id')
                ->unique()
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('savings_product_agreement_id')
                ->constrained(
                    table: 'savings_product_agreements',
                    indexName: 'sca_agreement_id_foreign'
                )
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('agreement_hash', 64);
            $table->string('schedule_hash', 64);

            $table->timestamp('accepted_at');

            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('savings_challenge_acceptances');
    }
};
