<?php

namespace App\Services\Dashboard;

use App\Enums\SavingsChallengeStatus as Status;
use App\Models\ContributionAllocation;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\SavingsSchedule;
use App\Models\User;
use App\Services\Finance\CustomerLiabilityService;
use Illuminate\Support\Facades\DB;

class CustomerSavingsDashboardService
{
    public function __construct(
        private readonly CustomerLiabilityService $liabilityService
    ) {}

    public function summary(User $user): array
    {
        $today = now('Africa/Accra')->toDateString();
        $challenges = SavingsChallenge::query()->where('user_id', $user->id)
            ->get(['id', 'name', 'status', 'target_amount', 'total_contributed']);
        $verified = $this->verifiedByChallenge($user);
        $pending = $this->pendingByChallenge($user);
        $totalContributed = '0.00';
        $pendingAmount = '0.00';
        $pendingCount = 0;
        $totalTarget = '0.00';
        $fundedAmount = '0.00';
        $outstandingTarget = '0.00';
        $payableIds = [];

        foreach ($verified as $amount) {
            $totalContributed = bcadd($totalContributed, $amount, 2);
        }
        foreach ($pending as $row) {
            $pendingAmount = bcadd($pendingAmount, $row['amount'], 2);
            $pendingCount += $row['count'];
        }

        foreach ($challenges as $challenge) {
            $target = (string) $challenge->target_amount;
            $amount = $verified[$challenge->id] ?? '0.00';
            if (in_array($challenge->status, [
                Status::PendingPayment, Status::Active, Status::Completed,
            ], true)) {
                $remaining = $this->remaining($target, $amount);
                $totalTarget = bcadd($totalTarget, $target, 2);
                $outstandingTarget = bcadd($outstandingTarget, $remaining, 2);
                $fundedAmount = bcadd($fundedAmount, bcsub($target, $remaining, 2), 2);
            }
            if ($challenge->status->canSubmitPayment()
                && bccomp($amount, $target, 2) < 0
                && bccomp((string) $challenge->total_contributed, $target, 2) < 0) {
                $payableIds[] = $challenge->id;
            }
        }

        $outstanding = SavingsSchedule::query()
            ->whereIn('savings_challenge_id', $payableIds)
            ->whereColumn('paid_amount', '<', 'expected_amount');

        $overdue = (clone $outstanding)->where('due_date', '<', $today);
        $overdueAmount = (clone $overdue)
            ->selectRaw('COALESCE(SUM(expected_amount - paid_amount), 0) AS total')
            ->value('total');

        $next = (clone $outstanding)->with('challenge:id,name')
            ->orderBy('due_date')->orderBy('period_number')->orderBy('id')->first();

        $nextContribution = $next ? [
            'challenge_id' => $next->savings_challenge_id,
            'challenge_name' => $next->challenge?->name,
            'due_date' => $next->due_date,
            'amount' => $this->remaining((string) $next->expected_amount, (string) $next->paid_amount),
            'is_overdue' => $next->due_date->toDateString() < $today,
            'requires_review' => bccomp(
                (string) $challenges->firstWhere('id', $next->savings_challenge_id)->total_contributed,
                $verified[$next->savings_challenge_id] ?? '0.00', 2
            ) !== 0,
            'pending_verification' => ($pending[$next->savings_challenge_id]['count'] ?? 0) > 0,
        ] : null;

        return [
            'savings_balance' => $this->liabilityService->balance($user->id),
            'verified_savings' => $totalContributed,
            'pending_payments' => $pendingAmount,
            'pending_payment_count' => $pendingCount,
            'total_target' => $totalTarget,
            'funded_amount' => $fundedAmount,
            'outstanding_target' => $outstandingTarget,
            'progress_percent' => $this->progress($fundedAmount, $totalTarget),
            'challenge_count' => $challenges->count(),
            'active_challenge_count' => $challenges->where('status', Status::Active)->count(),
            'completed_challenge_count' => $challenges->where('status', Status::Completed)->count(),
            'overdue_amount' => bcadd((string) $overdueAmount, '0', 2),
            'overdue_count' => (clone $overdue)->count(),
            'next_contribution' => $nextContribution,
            'verified_by_challenge' => $verified,
            'pending_by_challenge' => $pending,
            ...$this->payoutTotals($user),
        ];
    }

    /** Approved GHS allocations, scoped on both sides of the payment/schedule join. */
    public function verifiedByChallenge(User $user, ?array $ids = null): array
    {
        return ContributionAllocation::query()
            ->join('payments', 'payments.id', '=', 'contribution_allocations.payment_id')
            ->join('savings_schedules', 'savings_schedules.id', '=', 'contribution_allocations.savings_schedule_id')
            ->join('savings_challenges', 'savings_challenges.id', '=', 'savings_schedules.savings_challenge_id')
            ->where('payments.user_id', $user->id)
            ->where('savings_challenges.user_id', $user->id)
            ->where('payments.status', 'approved')
            ->where('payments.currency', 'GHS')
            ->whereColumn('payments.savings_challenge_id', 'savings_challenges.id')
            ->when($ids !== null, fn ($q) => $q->whereIn('savings_challenges.id', $ids))
            ->selectRaw('savings_challenges.id AS challenge_id, SUM(contribution_allocations.amount) AS total')
            ->groupBy('savings_challenges.id')
            ->pluck('total', 'challenge_id')
            ->map(fn ($amount) => bcadd((string) $amount, '0', 2))
            ->all();
    }

    public function pendingByChallenge(User $user, ?array $ids = null): array
    {
        return Payment::query()->where('payments.user_id', $user->id)
            ->where('payments.currency', 'GHS')->where('payments.status', 'pending')
            ->join('savings_challenges', 'savings_challenges.id', '=', 'payments.savings_challenge_id')
            ->where('savings_challenges.user_id', $user->id)
            ->when($ids !== null, fn ($q) => $q->whereIn('payments.savings_challenge_id', $ids))
            ->selectRaw('payments.savings_challenge_id AS challenge_id, SUM(payments.amount) AS total, COUNT(*) AS payment_count')
            ->groupBy('payments.savings_challenge_id')->get()
            ->mapWithKeys(fn ($row) => [$row->challenge_id => [
                'amount' => bcadd((string) $row->total, '0', 2),
                'count' => (int) $row->payment_count,
            ]])->all();
    }

    public function verifiedContributions(User $user, ?int $challengeId = null): string
    {
        $total = '0.00';
        foreach ($this->verifiedByChallenge($user, $challengeId === null ? null : [$challengeId]) as $amount) {
            $total = bcadd($total, $amount, 2);
        }
        return $total;
    }

    /** Display totals from the existing immutable payout posting records, not workflow status. */
    private function payoutTotals(User $user): array
    {
        $rows = DB::table('savings_payout_postings as posting')
            ->join('savings_payout_requests as payout', 'payout.id', '=', 'posting.savings_payout_request_id')
            ->join('savings_challenges as challenge', 'challenge.id', '=', 'payout.savings_challenge_id')
            ->where('payout.user_id', $user->id)->where('challenge.user_id', $user->id)
            ->where('posting.currency', 'GHS')->where('payout.currency', 'GHS')
            ->selectRaw("payout.id, SUM(CASE WHEN posting.posting_type = 'reservation' THEN posting.amount WHEN posting.posting_type IN ('settlement', 'reservation_reversal') THEN -posting.amount ELSE 0 END) AS reserved")
            ->selectRaw("SUM(CASE WHEN posting.posting_type = 'settlement' THEN posting.amount ELSE 0 END) AS settled")
            ->groupBy('payout.id')->get();

        $reserved = '0.00';
        $settled = '0.00';
        $requiresReview = false;
        foreach ($rows as $row) {
            $requiresReview = $requiresReview || bccomp((string) $row->reserved, '0', 2) < 0;
            $reserved = bcadd($reserved, (string) $row->reserved, 2);
            $settled = bcadd($settled, (string) $row->settled, 2);
        }
        return [
            'reserved_payouts' => $requiresReview ? null : $reserved,
            'settled_payouts' => $settled,
        ];
    }

    public function progress(string $contributed, string $target): float
    {
        if (bccomp($target, '0', 2) <= 0) {
            return 0;
        }
        return round(max(0, min(100, (float) bcdiv(bcmul($contributed, '100', 4), $target, 2))), 1);
    }

    public function remaining(string $target, string $contributed): string
    {
        $remaining = bcsub($target, $contributed, 2);
        return bccomp($remaining, '0', 2) > 0 ? $remaining : '0.00';
    }
}
