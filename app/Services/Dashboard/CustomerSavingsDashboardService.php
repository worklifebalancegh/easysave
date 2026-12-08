<?php

namespace App\Services\Dashboard;

use App\Enums\SavingsChallengeStatus as Status;
use App\Models\ContributionAllocation;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\SavingsSchedule;
use App\Models\User;
use App\Services\Finance\CustomerLiabilityService;

class CustomerSavingsDashboardService
{
    public function __construct(
        private readonly CustomerLiabilityService $liabilityService
    ) {}

    public function summary(User $user): array
    {
        $today = now('Africa/Accra')->toDateString();

        $challenges = SavingsChallenge::query()
            ->where('user_id', $user->id);

        $fundingChallenges = (clone $challenges)
            ->whereIn('status', [
                Status::PendingPayment->value,
                Status::Active->value,
                Status::Completed->value,
            ]);

        $payableChallenges = (clone $challenges)
            ->whereIn('status', [
                Status::PendingPayment->value,
                Status::Active->value,
            ]);

        $balance = $this->liabilityService->balance(
            $user->id
        );

        $totalContributed = $this->verifiedContributions(
            $user
        );

        $pendingPayments = Payment::query()
            ->where('user_id', $user->id)
            ->where('currency', 'GHS')
            ->where('status', 'pending');

        $pendingAmount = (string) (clone $pendingPayments)
            ->sum('amount');

        $totalTarget = (string) (clone $fundingChallenges)
            ->sum('target_amount');

        $fundedAmount = (string) (clone $fundingChallenges)
            ->sum('total_contributed');

        $outstandingTarget = $this->remaining(
            $totalTarget,
            $fundedAmount
        );

        $outstandingSchedules = SavingsSchedule::query()
            ->whereIn(
                'savings_challenge_id',
                (clone $payableChallenges)->select('id')
            )
            ->whereColumn(
                'paid_amount',
                '<',
                'expected_amount'
            );

        $overdueSchedules = (clone $outstandingSchedules)
            ->where('due_date', '<', $today);

        $overdueAmount = (string) (clone $overdueSchedules)
            ->selectRaw(
                'COALESCE(SUM(expected_amount - paid_amount), 0) AS total'
            )
            ->value('total');

        $nextSchedule = (clone $outstandingSchedules)
            ->with('challenge:id,name,challenge_code')
            ->orderBy('due_date')
            ->orderBy('period_number')
            ->orderBy('id')
            ->first();

        $nextContribution = $nextSchedule
            ? [
                'challenge_id' =>
                    $nextSchedule->savings_challenge_id,

                'challenge_name' =>
                    $nextSchedule->challenge->name,

                'due_date' =>
                    $nextSchedule->due_date,

                'amount' => $this->remaining(
                    (string) $nextSchedule->expected_amount,
                    (string) $nextSchedule->paid_amount
                ),

                'is_overdue' =>
                    $nextSchedule->due_date->toDateString()
                        < $today,
            ]
            : null;

        return [
            'savings_balance' => $balance,

            'verified_savings' => $totalContributed,

            'pending_payments' => $pendingAmount,

            'pending_payment_count' =>
                (clone $pendingPayments)->count(),

            'total_target' => $totalTarget,

            'funded_amount' => $fundedAmount,

            'outstanding_target' => $outstandingTarget,

            'progress_percent' => $this->progress(
                $fundedAmount,
                $totalTarget
            ),

            'challenge_count' =>
                (clone $challenges)->count(),

            'active_challenge_count' =>
                (clone $challenges)
                    ->where('status', Status::Active->value)
                    ->count(),

            'completed_challenge_count' =>
                (clone $challenges)
                    ->where('status', Status::Completed->value)
                    ->count(),

            'overdue_amount' => $overdueAmount,

            'overdue_count' =>
                (clone $overdueSchedules)->count(),

            'next_contribution' => $nextContribution,
        ];
    }

    public function verifiedContributions(
        User $user,
        ?int $challengeId = null
    ): string {

        $amount = ContributionAllocation::query()
            ->join(
                'payments',
                'payments.id',
                '=',
                'contribution_allocations.payment_id'
            )
            ->join(
                'savings_schedules',
                'savings_schedules.id',
                '=',
                'contribution_allocations.savings_schedule_id'
            )
            ->join(
                'savings_challenges',
                'savings_challenges.id',
                '=',
                'savings_schedules.savings_challenge_id'
            )
            ->where('payments.user_id', $user->id)
            ->where('savings_challenges.user_id', $user->id)
            ->where('payments.status', 'approved')
            ->where('payments.currency', 'GHS')
            ->whereColumn(
                'payments.savings_challenge_id',
                'savings_challenges.id'
            )
            ->when(
                $challengeId !== null,
                fn ($query) => $query->where(
                    'savings_challenges.id',
                    $challengeId
                )
            )
            ->sum('contribution_allocations.amount');

        return bcadd((string) $amount, '0', 2);
    }

    public function progress(
        string $contributed,
        string $target
    ): float {

        if (bccomp($target, '0', 2) <= 0) {
            return 0;
        }

        $percentage = bcdiv(
            bcmul($contributed, '100', 4),
            $target,
            2
        );

        return round(
            max(0, min(100, (float) $percentage)),
            1
        );
    }

    public function remaining(
        string $target,
        string $contributed
    ): string {

        $remaining = bcsub(
            $target,
            $contributed,
            2
        );

        return bccomp($remaining, '0', 2) > 0
            ? $remaining
            : '0.00';
    }
}
