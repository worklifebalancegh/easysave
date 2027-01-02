<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('assisted_kyc_submissions', function (Blueprint $table) {
            $table->uuid('submission_id')->primary();
            $table->foreignId('customer_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('authorization_document_id')->unique()
                ->constrained('kyc_documents')->restrictOnDelete();
            $table->string('authorization_version', 40);
            $table->timestamp('authorization_recorded_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('assisted_kyc_submissions')->exists()) {
            throw new \RuntimeException('Cannot remove assisted KYC attribution after records have been created.');
        }
        Schema::dropIfExists('assisted_kyc_submissions');
    }
};
