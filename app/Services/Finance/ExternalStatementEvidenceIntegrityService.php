<?php

namespace App\Services\Finance;

use App\Enums\ExternalStatementStatus;
use App\Models\{ExternalStatement, ExternalStatementEvidence};
use App\Services\Finance\Statements\ExternalStatementValidationService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ExternalStatementEvidenceIntegrityService
{
    public function assertValid(ExternalStatement $statement): void
    {
        if ($statement->source_disk !== 'financial_statements' || $statement->status !== ExternalStatementStatus::Verified
            || !$statement->verified_at || !$statement->verified_by
            || (int)$statement->verified_by === (int)$statement->imported_by
            || !app(ExternalStatementValidationService::class)->validate($statement)['passed']) {
            throw ValidationException::withMessages(['statement'=>'Verified statement or normalized evidence is invalid.']);
        }
        $original = ExternalStatementEvidence::query()->where('external_statement_id',$statement->id)
            ->where('evidence_type','original_provider_statement')->limit(2)->get();
        if ($original->count()!==1) throw ValidationException::withMessages(['statement'=>'Exactly one original statement evidence file is required.']);
        $original=$original->first();
        if ($original->storage_disk !== 'financial_evidence') {
            throw ValidationException::withMessages(['statement'=>'Invalid original statement evidence disk.']);
        }
        $disk = Storage::disk('financial_evidence');
        if (!$disk->exists($original->storage_path)) throw ValidationException::withMessages(['statement'=>'Original statement evidence missing.']);
        $stream = $disk->readStream($original->storage_path);
        if (!is_resource($stream)) throw ValidationException::withMessages(['statement'=>'Original statement evidence unreadable.']);
        try {
            $ctx = hash_init('sha256');
            hash_update_stream($ctx,$stream);
            if (!hash_equals($original->sha256_hash,hash_final($ctx))) {
                throw ValidationException::withMessages(['statement'=>'Original statement evidence hash mismatch.']);
            }
        } finally { fclose($stream); }
    }
}
