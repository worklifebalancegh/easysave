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
        Schema::create('savings_product_agreements', function (Blueprint $table) {
            $table->id();
            
            $table->foreignId('savings_product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->unsignedInteger('version');
            $table->string('title');
            $table->longText('content');
            $table->string('content_hash', 64);

            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();

            $table->foreignId('published_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique([
                'savings_product_id',
                'version',
            ]);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('savings_product_agreements');
    }
};
