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
        Schema::create('savings_products', function (Blueprint $table) {
            $table->id();
            
            $table->string('name');
            $table->string('code')->unique();
            $table->text('description')->nullable();

            $table->string('category', 30);
            $table->string('frequency', 20);
            $table->string('amount_rule', 20);
            $table->string('start_rule', 20);

            $table->unsignedSmallInteger('periods');
            $table->decimal('minimum_amount', 15, 2);
            $table->decimal('maximum_amount', 15, 2)->nullable();

            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('version')->default(1);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'category']);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('savings_products');
    }
};
