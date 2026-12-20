<?php

namespace App\Services\Savings;

use App\Models\SavingsChallenge;
use App\Services\Finance\CustomerLiabilityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SavingsPayoutEligibilityService
{
    public function __construct(
        private CustomerLiabilityService $liability,
        private SavingsMaturityService $maturity
    ) {}

      public function assess(
          SavingsChallenge $challenge,
          ?int $existingPayoutId = null
      ): array {

        $challenge = SavingsChallenge::query()
            ->with([
                'user.customerProfile',
                'maturity',
                'schedules',
            ])
            ->findOrFail($challenge->id);

        $user = $challenge->user;

        $profile = $user->customerProfile;

        $record = $challenge->maturity;

        $today = today('Africa/Accra')->toDateString();

        $target = (string) $challenge->target_amount;

        $funded = (string) $challenge->total_contributed;

        $balance = '0.00';

        $checks = [];

        /*
        |--------------------------------------------------------------------------
        | Customer account
        |--------------------------------------------------------------------------
        */

        $checks['customer_account'] =
            $user->hasRole('customer')
            && $user->is_active
            && $user->account_status === 'approved'
            && $user->hasVerifiedEmail()
            && !$user->must_change_password;

        $checks['identity_verified'] =
            $profile !== null
            && $profile->kyc_status === 'verified';

        $checks['identity_corrections_clear'] = false;

        // Phase 2D.2 integration.
        if (
            $profile
            && method_exists($profile, 'correctionRequests')
        ) {
            $checks['identity_corrections_clear'] =
                !$profile->correctionRequests()
                    ->where('status', 'pending')
                    ->exists();
        }

        /*
        |--------------------------------------------------------------------------
        | Accepted agreement
        |--------------------------------------------------------------------------
        */

        $acceptance = null;

        try {

            $acceptance = $this->maturity
                ->validAcceptance($challenge);

        } catch (ValidationException $exception) {

            // Missing or inconsistent agreement.
        }

        $checks['agreement_valid'] =
            $acceptance !== null;

        /*
        |--------------------------------------------------------------------------
        | Contractual maturity
        |--------------------------------------------------------------------------
        */

        $checks['maturity_confirmed'] =
            $record !== null
            && $record->isConfirmed()
            && $acceptance !== null
            && (int) $record->savings_challenge_acceptance_id
                === (int) $acceptance->id
            && hash_equals(
                $record->agreement_hash,
                $acceptance->agreement_hash
            )
            && $challenge->end_date !== null
            && $record->maturity_date->toDateString()
                >= $challenge->end_date->toDateString();

        // Conservative rule:
        // payout assessment begins after maturity day ends.

        $checks['maturity_reached'] =
            $checks['maturity_confirmed']
            && $record->maturity_date->toDateString()
                < $today;

        /*
        |--------------------------------------------------------------------------
        | Savings completion
        |--------------------------------------------------------------------------
        */

        $checks['challenge_completed'] =
            $challenge->status->value === 'completed';

        $checks['target_funded'] =
            bccomp($target, '0.00', 2) > 0
            && bccomp($funded, $target, 2) === 0;

        $scheduledTarget = '0.00';

        $scheduledPaid = '0.00';

        $allPaid = $challenge->schedules->isNotEmpty();

        foreach ($challenge->schedules as $schedule) {

            $expected = (string) $schedule->expected_amount;

            $paid = (string) $schedule->paid_amount;

            $scheduledTarget = bcadd(
                $scheduledTarget,
                $expected,
                2
            );

            $scheduledPaid = bcadd(
                $scheduledPaid,
                $paid,
                2
            );

            if (
                bccomp($expected, '0.00', 2) <= 0
                || bccomp($expected, $paid, 2) !== 0
                || $schedule->status !== 'paid'
            ) {
                $allPaid = false;
            }
        }

        $checks['schedule_funded'] =
            $allPaid
            && bccomp($scheduledTarget, $target, 2) === 0
            && bccomp($scheduledPaid, $funded, 2) === 0;

        /*
        |--------------------------------------------------------------------------
        | Pending and approved payments
        |--------------------------------------------------------------------------
        */

        $payments = DB::table('payments')
            ->where(
                'savings_challenge_id',
                $challenge->id
            );

        $checks['no_pending_payments'] =
            !(clone $payments)
                ->where('status', 'pending')
                ->exists();

        $approved = (clone $payments)
            ->where('status', 'approved');

        $invalidPayments = (clone $approved)
            ->where(function ($query) use ($user) {

                $query->where('user_id', '!=', $user->id)
                    ->orWhere('currency', '!=', 'GHS')
                    ->orWhere('amount', '<=', 0);
            })
            ->exists();

        $approvedTotal = (string) (clone $approved)
            ->sum('amount');

        $checks['approved_payments_match'] =
            !$invalidPayments
            && bccomp($approvedTotal, $funded, 2) === 0;

        /*
        |--------------------------------------------------------------------------
        | Contribution allocation integrity
        |--------------------------------------------------------------------------
        */

        $checks['allocations_match'] =
            $this->allocationsMatch($challenge);

        /*
        |--------------------------------------------------------------------------
        | Customer financial liability
        |--------------------------------------------------------------------------
        */

        try {

            $balance = $this->liability->balance(
                (int) $user->id,
                (int) $challenge->id
            );

            $checks['liability_matches'] =
                bccomp($balance, '0.00', 2) > 0
                && bccomp($balance, $funded, 2) === 0;

        } catch (\RuntimeException $exception) {

            report($exception);

            $checks['liability_matches'] = false;
        }

        /*
        |--------------------------------------------------------------------------
        | Verified payout destination
        |--------------------------------------------------------------------------
        */

        $checks['payout_account_verified'] = false;

        if (method_exists($user, 'payoutAccounts')) {

            $checks['payout_account_verified'] =
                $user->payoutAccounts()
                    ->where('status', 'verified')
                    ->where('currency', 'GHS')
                    ->exists();
        }


        /*
        |--------------------------------------------------------------------------
        | Blocking payout requests
        |--------------------------------------------------------------------------
        */

        $checks['no_blocking_payout'] = true;

        if (method_exists($challenge, 'payoutRequests')) {

            $blockingPayoutExists = $challenge
                ->payoutRequests()
                ->where('active_slot', 1)
                ->when(
                    $existingPayoutId !== null,
                    fn ($query) => $query->where(
                        'id',
                        '!=',
                        $existingPayoutId
                    )
                )
                ->exists();

            $checks['no_blocking_payout'] = !$blockingPayoutExists;
        }

        /*
        |--------------------------------------------------------------------------
        | Assessment result
        |--------------------------------------------------------------------------
        */

        $failed = array_keys(
            array_filter(
                $checks,
                fn ($passed) => !$passed
            )
        );

        $eligible = count($failed) === 0;

        return [
            'challenge_id' => $challenge->id,

            'customer_id' => $user->id,

            'currency' => 'GHS',

            'eligible' => $eligible,

            'checks' => $checks,

            'failed_checks' => $failed,

            'target_amount' => $target,

            'recorded_funding' => $funded,

            'ledger_balance' => $balance,

            'maturity_date' =>
                $record?->maturity_date?->toDateString(),

            'indicative_gross_amount' =>
                $eligible ? $balance : '0.00',

            'assessed_at' => now()->toIso8601String(),
        ];
    }

    private function allocationsMatch(
        SavingsChallenge $challenge
    ): bool {

        $invalidPaymentAllocations = DB::table(
            'payments as p'
        )
            ->leftJoin(
                'contribution_allocations as ca',
                'ca.payment_id',
                '=',
                'p.id'
            )
            ->leftJoin(
                'savings_schedules as ss',
                'ss.id',
                '=',
                'ca.savings_schedule_id'
            )
            ->where(
                'p.savings_challenge_id',
                $challenge->id
            )
            ->where('p.status', 'approved')
            ->select('p.id', 'p.amount')
            ->groupBy('p.id', 'p.amount')
            ->havingRaw('
                COUNT(ca.id) = 0

                OR COALESCE(SUM(ca.amount), 0)
                    != p.amount

                OR SUM(CASE
                    WHEN ca.id IS NOT NULL
                        AND (
                            ss.id IS NULL
                            OR ss.savings_challenge_id
                                != ?
                            OR ca.amount <= 0
                        )
                    THEN 1 ELSE 0
                END) > 0
            ', [$challenge->id]);

        if (
            DB::query()
                ->fromSub(
                    $invalidPaymentAllocations,
                    'invalid_payments'
                )
                ->exists()
        ) {
            return false;
        }

        $invalidSchedules = DB::table(
            'savings_schedules as ss'
        )
            ->leftJoin(
                'contribution_allocations as ca',
                'ca.savings_schedule_id',
                '=',
                'ss.id'
            )
            ->leftJoin(
                'payments as p',
                'p.id',
                '=',
                'ca.payment_id'
            )
            ->where(
                'ss.savings_challenge_id',
                $challenge->id
            )
            ->select('ss.id', 'ss.paid_amount')
            ->groupBy('ss.id', 'ss.paid_amount')
            ->havingRaw('
                COALESCE(SUM(ca.amount), 0)
                    != ss.paid_amount

                OR SUM(CASE
                    WHEN ca.id IS NOT NULL
                        AND (
                            p.id IS NULL
                            OR p.status != ?
                            OR p.currency != ?
                            OR p.user_id != ?
                            OR p.savings_challenge_id != ?
                            OR ca.amount <= 0
                        )
                    THEN 1 ELSE 0
                END) > 0
            ', [
                'approved',
                'GHS',
                $challenge->user_id,
                $challenge->id,
            ]);

        return !DB::query()
            ->fromSub(
                $invalidSchedules,
                'invalid_schedules'
            )
            ->exists();
    }
}
