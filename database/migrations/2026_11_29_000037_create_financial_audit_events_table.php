<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_audit_events', function (Blueprint $table) {

            $table->id();

            $table->uuid('event_reference')->unique();

            $table->foreignId('actor_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('action', 100);

            $table->string('subject_type', 100);

            $table->unsignedBigInteger('subject_id');

            $table->json('metadata')->nullable();

            $table->string('request_reference', 100)->nullable();

            $table->timestamp('occurred_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);

            $table->index(['actor_id', 'occurred_at']);

            $table->index(['action', 'occurred_at']);
        });

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_financial_audit_no_update
BEFORE UPDATE ON financial_audit_events
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Financial audit events are immutable';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_financial_audit_no_delete
BEFORE DELETE ON financial_audit_events
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Financial audit events cannot be deleted';
END
SQL);
    }

    public function down(): void
    {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_financial_audit_no_update'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_financial_audit_no_delete'
        );

        Schema::dropIfExists('financial_audit_events');
    }
};
