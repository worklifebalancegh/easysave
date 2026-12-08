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
        Schema::create('payment_destinations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('provider', 30);
            $table->string('phone_number', 20);
            $table->string('account_name');
            $table->string('currency', 3)->default('GHS');
            $table->boolean('is_active')->default(false);

            $table->string('verification_status', 20)
                ->default('pending')->index();

            $table->foreignId('verified_by')
                ->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('verified_at')->nullable();
            $table->text('verification_note')->nullable();

            $table->foreignId('created_by')
               ->nullable()
               ->constrained('users')
               ->restrictOnDelete();

            $table->string('ownership_evidence_path')->nullable();
            $table->string('ownership_evidence_sha256', 64)->nullable();

            $table->foreignId('ledger_account_id')
             ->nullable()
             ->constrained('ledger_accounts')
             ->restrictOnDelete();

            $table->unique(
               'ledger_account_id',
               'payment_destination_gl_unique'
            );

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_destinations');
    }
};
