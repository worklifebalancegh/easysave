<?php

namespace App\Services\Finance\Statements;

use App\Enums\ExternalStatementStatus;
use App\Models\ExternalFinancialAccount;
use App\Models\ExternalStatement;
use App\Models\ExternalStatementReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Models\ExternalStatementEvidence;

class ExternalStatementVerificationService
{
    public function __construct(
        private readonly ExternalStatementValidationService $validator
    ) {}

    public function verify(
        ExternalStatement $statement,
        User $verifier,
        string $notes,
        bool $sourceIndependentlyConfirmed,
        bool $openingBalanceConfirmed
    ): ExternalStatement {
        abort_unless(
            $verifier->can('finance.statements.verify'),
            403
        );

        return DB::transaction(function () use (
            $statement,
            $verifier,
            $notes,
            $sourceIndependentlyConfirmed,
            $openingBalanceConfirmed
        ) {
            $account = ExternalFinancialAccount::query()
                ->lockForUpdate()
                ->findOrFail(
                    $statement->external_financial_account_id
                );

            $statement = ExternalStatement::query()
                ->lockForUpdate()
                ->findOrFail($statement->id);


            $original = ExternalStatementEvidence::query()
                ->where('external_statement_id', $statement->id)
                ->where('evidence_type', 'original_provider_statement')
                ->limit(2)->get();
            abort_unless($original->count()===1,422,'Exactly one original statement evidence file is required.');
            $original=$original->first();

            $disk = Storage::disk('financial_evidence');

            abort_unless(
                $original->storage_disk === 'financial_evidence'
                && $disk->exists($original->storage_path),
                422,
                'Original provider evidence is unavailable.'
            );

            $hash = hash_file(
                'sha256',
                $disk->path($original->storage_path)
            );

            abort_unless(
                is_string($hash)
                && hash_equals($original->sha256_hash, $hash),
                422,
                'Original provider evidence integrity check failed.'
            );

            abort_unless(
                $account->status === 'active',
                422,
                'External account is not active.'
            );

            abort_unless(
                $statement->status
                    === ExternalStatementStatus::PendingVerification,
                422,
                'Statement is not awaiting verification.'
            );

            abort_if(
                (int) $statement->imported_by
                    === (int) $verifier->id,
                403,
                'Statement requires independent verification.'
            );

            abort_unless(
                $sourceIndependentlyConfirmed,
                422,
                'Official provider evidence must be confirmed.'
            );

            abort_unless(
                mb_strlen(trim($notes)) >= 20,
                422,
                'Document the independent verification evidence.'
            );

            $earlierUnverified = ExternalStatement::query()
                ->where(
                    'external_financial_account_id',
                    $account->id
                )
                ->where(
                    'period_start_at',
                    '<',
                    $statement->period_start_at
                )
                ->where('status', '!=', 'verified')
                ->exists();

            abort_if(
                $earlierUnverified,
                422,
                'Earlier statement periods require review first.'
            );

            $validation = $this->validator->validate($statement);

            if (!$validation['passed']) {
                throw ValidationException::withMessages([
                    'statement' =>
                        'Statement integrity validation failed.',
                ]);
            }

            abort_if(
                $validation['first_statement']
                    && !$openingBalanceConfirmed,
                422,
                'Initial opening balance requires independent confirmation.'
            );

            $statement->forceFill([
                'status' => ExternalStatementStatus::Verified,
                'verified_by' => $verifier->id,
                'verified_at' => now(),
            ])->save();

            $review = new ExternalStatementReview();

            $review->forceFill([
                'external_statement_id' => $statement->id,
                'reviewed_by' => $verifier->id,
                'decision' => 'verified',
                'notes' => $notes,
                'validation_results' => [
                    ...$validation,
                    'source_confirmed' =>
                        $sourceIndependentlyConfirmed,
                    'opening_balance_confirmed' =>
                        $openingBalanceConfirmed,
                ],
                'created_at' => now(),
            ])->save();

            return $statement;

        }, 3);
    }

    public function reject(
        ExternalStatement $statement,
        User $verifier,
        string $reason
    ): void {
        abort_unless(
            $verifier->can('finance.statements.verify'),
            403
        );

        abort_unless(
            mb_strlen(trim($reason)) >= 20,
            422,
            'A rejection reason is required.'
        );

        DB::transaction(function () use (
            $statement,
            $verifier,
            $reason
        ) {
            $statement = ExternalStatement::query()
                ->lockForUpdate()
                ->findOrFail($statement->id);

            abort_unless(
                $statement->status
                    === ExternalStatementStatus::PendingVerification,
                422
            );

            abort_if(
                (int) $statement->imported_by
                    === (int) $verifier->id,
                403
            );

            $statement->forceFill([
                'status' => ExternalStatementStatus::Rejected,
            ])->save();

            $review = new ExternalStatementReview();

            $review->forceFill([
                'external_statement_id' => $statement->id,
                'reviewed_by' => $verifier->id,
                'decision' => 'rejected',
                'notes' => $reason,
                'created_at' => now(),
            ])->save();

        }, 3);
    }
}
