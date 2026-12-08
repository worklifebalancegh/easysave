<?php

namespace App\Services\Finance\Statements;

use App\Models\ExternalStatement;
use App\Models\ExternalStatementEvidence;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class StatementEvidenceService
{
    public function attachOriginal(
        ExternalStatement $statement,
        UploadedFile $file,
        User $officer
    ): ExternalStatementEvidence {

        abort_unless(
            $officer->can('finance.statements.import'),
            403
        );

        // This method owns its database transaction.
        abort_if(
            DB::transactionLevel() > 0,
            500,
            'Evidence attachment requires an independent transaction.'
        );

        abort_unless(
            $file->isValid()
            && $file->getSize() <= 20 * 1024 * 1024,
            422,
            'Invalid financial evidence file.'
        );

        $mime = $file->getMimeType();

        abort_unless(
            in_array($mime, [
                'application/pdf',
                'text/plain',
                'text/csv',
                'application/csv',
            ], true),
            422,
            'Unsupported evidence file format.'
        );

        $hash = hash_file('sha256', $file->getRealPath());

        if (!is_string($hash)) {
            throw new RuntimeException(
                'Unable to calculate evidence hash.'
            );
        }

        $disk = Storage::disk('financial_evidence');

        $directory = 'statements/' . $statement->id;

        $filename = (string) Str::uuid() . '.evidence';

        $path = $disk->putFileAs(
            $directory,
            $file,
            $filename
        );

        try {

            $storedHash = hash_file(
                'sha256',
                $disk->path($path)
            );

            if (
                !is_string($storedHash)
                || !hash_equals($hash, $storedHash)
            ) {
                throw new RuntimeException(
                    'Stored evidence hash mismatch.'
                );
            }

            return DB::transaction(function () use (
                $statement,
                $file,
                $officer,
                $mime,
                $hash,
                $path
            ) {

                $statement = ExternalStatement::query()
                    ->lockForUpdate()
                    ->findOrFail($statement->id);

                abort_unless(
                    $statement->status->value === 'pending_verification',
                    422,
                    'Original evidence cannot be changed after review.'
                );

                $exists = ExternalStatementEvidence::query()
                    ->where('external_statement_id', $statement->id)
                    ->where(
                        'evidence_type',
                        'original_provider_statement'
                    )
                    ->exists();

                abort_if(
                    $exists,
                    422,
                    'Original provider evidence already exists.'
                );

                $evidence = new ExternalStatementEvidence();

                $evidence->forceFill([
                    'external_statement_id' => $statement->id,

                    'evidence_type' => 'original_provider_statement',

                    'storage_disk' => 'financial_evidence',

                    'storage_path' => $path,

                    'sha256_hash' => $hash,

                    'mime_type' => $mime,

                    'file_size' => $file->getSize(),

                    'uploaded_by' => $officer->id,

                    'created_at' => now(),
                ])->save();

                return $evidence;

            }, 3);

        } catch (Throwable $exception) {

            // Retain the file if database commit outcome is uncertain.
            // A controlled orphan-file cleanup process should reconcile
            // storage objects against database evidence references.

            report($exception);

            throw $exception;
        }
    }
}
