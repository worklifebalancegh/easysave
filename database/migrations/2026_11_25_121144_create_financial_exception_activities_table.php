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
        Schema::create('financial_exception_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId(
                  'financial_reconciliation_exception_id'
              )
                  ->constrained(
                      'financial_reconciliation_exceptions',
                      indexName: 'fea_exception_fk'
                  )
                  ->restrictOnDelete();

              $table->foreignId('actor_id')
                  ->constrained('users')
                  ->restrictOnDelete();

              $table->string('action', 60);

              $table->string('previous_status', 30)
                  ->nullable();

              $table->string('new_status', 30);

              $table->text('note')->nullable();

              $table->json('metadata')->nullable();

              $table->timestamp('created_at')->useCurrent();

              $table->index(
                  [
                      'financial_reconciliation_exception_id',
                      'created_at',
                  ],
                  'fea_exception_date_idx'
              );

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('financial_exception_activities');
    }
};
