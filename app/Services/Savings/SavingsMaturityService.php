<?php

namespace App\Services\Savings;

use App\Models\User;
use App\Models\SavingsChallenge;
use App\Models\SavingsChallengeMaturity;
use App\Services\Finance\FinancialAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SavingsMaturityService
{
    public function __construct(
        private FinancialAuditService $audit
    ) {}

    public function record(
        User $officer,
        SavingsChallenge $challenge,
        array $data
    ): SavingsChallengeMaturity {

        $this->authorizeOfficer(
            $officer,
            'savings-maturity.record'
        );

        $validated = Validator::make($data, [
            'maturity_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'contract_reference' => [
                'required',
                'string',
                'min:20',
                'max:2000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $officer,
            $challenge,
            $validated
        ) {

            $challenge = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($challenge->id);

            $this->assertReviewable($challenge);

            $acceptance = $this->validAcceptance(
                $challenge
            );

            if (
                $validated['maturity_date']
                < $challenge->end_date->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'maturity_date' =>
                        'Maturity cannot precede the final scheduled date.',
                ]);
            }

            $record = SavingsChallengeMaturity::query()
                ->where(
                    'savings_challenge_id',
                    $challenge->id
                )
                ->lockForUpdate()
                ->first();

            $oldDate = $record?->maturity_date
                ?->toDateString();

            if ($record) {

                if (
                    $record->isConfirmed()
                    || $record->confirmed_at !== null
                    || (int) $record->recorded_by
                        !== (int) $officer->id
                    || (int) $record->savings_challenge_acceptance_id
                        !== (int) $acceptance->id
                    || !hash_equals(
                        $record->agreement_hash,
                        $acceptance->agreement_hash
                    )
                ) {
                    throw ValidationException::withMessages([
                        'maturity' =>
                            'This maturity record cannot be modified.',
                    ]);
                }

                $record->forceFill($validated)->save();

            } else {

                $record = new SavingsChallengeMaturity();

                $record->forceFill([
                    ...$validated,

                    'savings_challenge_id' =>
                        $challenge->id,

                    'savings_challenge_acceptance_id' =>
                        $acceptance->id,

                    'agreement_hash' =>
                        $acceptance->agreement_hash,

                    'recorded_by' => $officer->id,
                ])->save();
            }

            $this->audit->record(
                $officer,
                'savings_maturity.recorded',
                'savings_challenge_maturity',
                $record->id,
                [
                    'challenge_id' => $challenge->id,
                    'previous_date' => $oldDate,
                    'maturity_date' =>
                        $record->maturity_date->toDateString(),
                ]
            );

            return $record;

        }, 3);
    }

    public function confirm(
        User $officer,
        SavingsChallenge $challenge
    ): SavingsChallengeMaturity {

        $this->authorizeOfficer(
            $officer,
            'savings-maturity.confirm'
        );

        return DB::transaction(function () use (
            $officer,
            $challenge
        ) {

            $challenge = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($challenge->id);

            $this->assertReviewable($challenge);

            $record = SavingsChallengeMaturity::query()
                ->where(
                    'savings_challenge_id',
                    $challenge->id
                )
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->confirmed_at !== null) {
                throw ValidationException::withMessages([
                    'maturity' =>
                        'This maturity record is already confirmed.',
                ]);
            }

            if (
                (int) $record->recorded_by
                === (int) $officer->id
            ) {
                throw ValidationException::withMessages([
                    'maturity' =>
                        'An independent officer must confirm maturity.',
                ]);
            }

            $acceptance = $this->validAcceptance(
                $challenge
            );

            if (
                (int) $record->savings_challenge_acceptance_id
                    !== (int) $acceptance->id

                || !hash_equals(
                    $record->agreement_hash,
                    $acceptance->agreement_hash
                )

                || $record->maturity_date->toDateString()
                    < $challenge->end_date->toDateString()
            ) {
                throw ValidationException::withMessages([
                    'maturity' =>
                        'The maturity record is inconsistent with the challenge.',
                ]);
            }

            $record->forceFill([
                'confirmed_by' => $officer->id,
                'confirmed_at' => now(),
            ])->save();

            $this->audit->record(
                $officer,
                'savings_maturity.confirmed',
                'savings_challenge_maturity',
                $record->id,
                [
                    'challenge_id' => $challenge->id,
                    'maturity_date' =>
                        $record->maturity_date->toDateString(),
                ]
            );

            return $record;

        }, 3);
    }

    public function validAcceptance(
        SavingsChallenge $challenge
    ) {

        $acceptance = $challenge->acceptance()
            ->with('agreement')
            ->first();

        $agreement = $acceptance?->agreement;

        if (
            !$acceptance
            || !$agreement
            || (int) $acceptance->user_id
                !== (int) $challenge->user_id
            || (int) $agreement->savings_product_id
                !== (int) $challenge->savings_product_id
            || !hash_equals(
                $acceptance->agreement_hash,
                $agreement->content_hash
            )
            || !hash_equals(
                $acceptance->agreement_hash,
                hash('sha256', $agreement->content)
            )
        ) {
            throw ValidationException::withMessages([
                'agreement' =>
                    'Valid accepted savings terms are required.',
            ]);
        }

        return $acceptance;
    }

    private function assertReviewable(
        SavingsChallenge $challenge
    ): void {

        if (!in_array(
            $challenge->status->value,
            ['pending_payment', 'active', 'completed'],
            true
        ) || !$challenge->end_date) {

            throw ValidationException::withMessages([
                'challenge' =>
                    'This challenge cannot undergo maturity review.',
            ]);
        }
    }

    private function authorizeOfficer(
        User $officer,
        string $permission
    ): void {

        abort_unless(
            $officer->is_active
            && $officer->hasRole('admin')
            && $officer->can($permission),
            403
        );
    }
}
