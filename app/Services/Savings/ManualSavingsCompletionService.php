<?php

namespace App\Services\Savings;

use App\Enums\SavingsChallengeStatus;
use App\Models\SavingsChallenge;
use App\Models\User;
use App\Services\SavingsCompletionService;
use App\Services\Finance\FinancialAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ManualSavingsCompletionService
{
    private const REQUIRED_CHECKS = [
        'customer_account',
        'identity_verified',
        'identity_corrections_clear',
        'agreement_valid',
        'target_funded',
        'schedule_funded',
        'no_pending_payments',
        'approved_payments_match',
        'allocations_match',
        'liability_matches',
        'no_blocking_payout',
    ];

    public function __construct(
        private readonly SavingsPayoutEligibilityService $eligibility,
        private readonly SavingsCompletionService $completion,
        private readonly FinancialAuditService $audit
    ) {
    }

    /**
     * Assess whether a challenge can be manually completed.
     *
     * This method does not modify financial records.
     */
    public function assess(SavingsChallenge $challenge): array
    {
        $assessment = $this->eligibility->assess($challenge);

        $checks = [
            'scheduled_end_passed' =>
                SavingsCompletionService::scheduledEndPassed($challenge),
            'challenge_active' =>
                $challenge->status === SavingsChallengeStatus::Active,
        ];

        foreach (self::REQUIRED_CHECKS as $check) {

            $checks[$check] =
                ($assessment['checks'][$check] ?? false) === true;

        }

        $failedChecks = array_keys(
            array_filter(
                $checks,
                fn ($passed) => $passed !== true
            )
        );

        return [
            'challenge_id' => $challenge->id,
            'eligible' => empty($failedChecks),
            'checks' => $checks,
            'failed_checks' => $failedChecks,
            'target_amount' => $assessment['target_amount'],
            'recorded_funding' => $assessment['recorded_funding'],
            'ledger_balance' => $assessment['ledger_balance'],
            'currency' => $assessment['currency'],
            'assessed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Complete a fully funded savings challenge.
     */
    public function complete(
        User $admin,
        SavingsChallenge $challenge,
        string $reason
    ): SavingsChallenge {

        if (!config('savings.manual_completion_enabled', false)) {

            throw ValidationException::withMessages([
                'challenge' =>
                    'Manual challenge completion is currently disabled.',
            ]);
        }

        $reason = trim($reason);

        if (
            mb_strlen($reason) < 20
            || mb_strlen($reason) > 1000
        ) {

            throw ValidationException::withMessages([
                'reason' =>
                    'Provide a completion reason between 20 and 1000 characters.',
            ]);
        }

        return DB::transaction(function () use (
            $admin,
            $challenge,
            $reason
        ) {

            $admin = User::query()->findOrFail($admin->id);

            if (
                !$admin->is_active
                || !$admin->hasVerifiedEmail()
                || $admin->must_change_password
                || $admin->hasRole('customer')
                || !$admin->can('savings-challenges.complete')
            ) {

                throw new AuthorizationException(
                    'You are not authorized to complete savings challenges.'
                );
            }

            /*
             * Lock customer and challenge records.
             */

            $customer = User::query()
                ->lockForUpdate()
                ->findOrFail($challenge->user_id);

            $customer->customerProfile()
                ->lockForUpdate()
                ->first();

            $challenge = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($challenge->id);

            if (
                (int) $challenge->user_id !== (int) $customer->id
                || (int) $admin->id === (int) $customer->id
            ) {

                throw new AuthorizationException(
                    'Invalid challenge ownership or officer.'
                );
            }

            /*
             * Prevent duplicate completion.
             */

            if (
                $challenge->status ===
                SavingsChallengeStatus::Completed
            ) {

                throw ValidationException::withMessages([
                    'challenge' =>
                        'This savings challenge is already completed.',
                ]);
            }

            /*
             * Lock savings schedules.
             */

            $challenge->schedules()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /*
             * Reassess all completion requirements.
             */

            $assessment = $this->assess($challenge);

            if (!$assessment['eligible']) {

                throw ValidationException::withMessages([
                    'challenge' =>
                        'Challenge completion blocked. Failed checks: '
                        . implode(', ', $assessment['failed_checks']),
                ]);
            }

            $previousStatus = $challenge->status->value;

            /*
             * Invoke the existing completion service.
             *
             * Never directly override the challenge status.
             */

            $this->completion
                ->completeIfFullyFunded($challenge);

            $challenge->refresh();

            if (
                $challenge->status !==
                    SavingsChallengeStatus::Completed
                || !$challenge->completed_at
            ) {

                throw ValidationException::withMessages([
                    'challenge' =>
                        'The savings completion service could not complete this challenge.',
                ]);
            }

            /*
             * Record administrative audit evidence.
             */

            $this->audit->record(
                $admin,
                'savings.challenge.manually_completed',
                'savings_challenge',
                $challenge->id,
                [
                    'customer_id' => $customer->id,
                    'previous_status' => $previousStatus,
                    'new_status' => $challenge->status->value,
                    'completion_method' => 'manual_admin',
                    'reason' => $reason,
                    'target_amount' =>
                        $assessment['target_amount'],
                    'recorded_funding' =>
                        $assessment['recorded_funding'],
                    'ledger_balance' =>
                        $assessment['ledger_balance'],
                    'currency' => $assessment['currency'],
                    'checks' => $assessment['checks'],
                    'completed_at' =>
                        $challenge->completed_at->toIso8601String(),
                ]
            );

            return $challenge;

        }, 3);
    }
}
