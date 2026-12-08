<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'external_statement_evidence',
            function (Blueprint $table) {

                $table->id();

                $table->foreignId('external_statement_id')
                    ->constrained(
                        'external_statements',
                        indexName: 'ese_stmt_id_fk'
                    )
                    ->restrictOnDelete();

                $table->enum('evidence_type', [
                    'original_provider_statement',
                    'normalized_statement',
                    'provider_confirmation',
                    'supporting_document',
                ]);

                $table->string('storage_disk', 80);

                $table->string('storage_path', 500);

                $table->char('sha256_hash', 64);

                $table->string('mime_type', 150);

                $table->unsignedBigInteger('file_size');

                $table->string('normalizer_version', 100)
                    ->nullable();

                $table->foreignId('derived_from_id')
                    ->nullable()
                    ->constrained(
                        'external_statement_evidence',
                        indexName: 'ese_derived_from_fk'
                    )
                    ->restrictOnDelete();

                $table->foreignId('uploaded_by')
                    ->constrained(
                        'users',
                        indexName: 'ese_uploaded_by_fk'
                    )
                    ->restrictOnDelete();

                $table->timestamp('created_at')->useCurrent();

                $table->index(
                    [
                        'external_statement_id',
                        'evidence_type',
                    ],
                    'ese_stmt_id_ev_type_idx'
                );
            }
        );

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ese_no_update
BEFORE UPDATE ON external_statement_evidence
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Statement evidence is immutable';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_ese_no_delete
BEFORE DELETE ON external_statement_evidence
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Statement evidence cannot be deleted';
END
SQL);
    }

    public function down(): void
    {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_ese_no_update'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_ese_no_delete'
        );

        Schema::dropIfExists('external_statement_evidence');
    }
};
