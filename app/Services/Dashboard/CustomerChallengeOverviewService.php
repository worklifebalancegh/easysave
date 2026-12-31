<?php

namespace App\Services\Dashboard;

use App\Models\SavingsChallenge;
use App\Models\SavingsSchedule;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CustomerChallengeOverviewService
{
    /**
     * Read the persisted schedule, rather than applying or reallocating a payment.
     * Compare it to the verified allocation total supplied by the existing read model.
     */
    public function scheduleSummary(SavingsChallenge $challenge, string $today, string $verifiedAmount): array
    {
        $base = $challenge->schedules();
        $row = (clone $base)->toBase()->selectRaw(
            'COUNT(*) AS total, '
            . 'COALESCE(SUM(CASE WHEN expected_amount > 0 AND paid_amount = expected_amount THEN 1 ELSE 0 END), 0) AS paid, '
            . 'COALESCE(SUM(expected_amount), 0) AS expected_total, '
            . 'COALESCE(SUM(paid_amount), 0) AS recorded_paid, '
            . 'COALESCE(SUM(CASE WHEN expected_amount > paid_amount THEN expected_amount - paid_amount ELSE 0 END), 0) AS remaining, '
            . 'COALESCE(SUM(CASE WHEN expected_amount <= 0 OR paid_amount < 0 OR paid_amount > expected_amount THEN 1 ELSE 0 END), 0) AS invalid_count'
        )->first();

        $outstanding = $challenge->schedules()->outstanding();
        $overdueCount = 0;
        $overdueAmount = '0.00';
        $next = null;

        if ($challenge->status->canSubmitPayment()) {
            $overdue = (clone $outstanding)->whereDate('due_date', '<', $today);
            $overdueCount = (clone $overdue)->count();
            $overdueAmount = bcadd((string) $overdue->toBase()
                ->selectRaw('COALESCE(SUM(expected_amount - paid_amount), 0) AS total')
                ->first()->total, '0', 2);
            $next = (clone $outstanding)->orderBy('due_date')->orderBy('period_number')->orderBy('id')->first();
        }

        $recordedPaid = bcadd((string) $row->recorded_paid, '0', 2);
        $expected = bcadd((string) $row->expected_total, '0', 2);
        $requiresReview = (int) $row->total === 0
            || (int) $row->invalid_count > 0
            || bccomp($expected, (string) $challenge->target_amount, 2) !== 0
            || bccomp($recordedPaid, $verifiedAmount, 2) !== 0
            || bccomp((string) $challenge->total_contributed, $verifiedAmount, 2) !== 0;

        return [
            'total' => (int) $row->total,
            'paid' => (int) $row->paid,
            'recorded_paid' => $recordedPaid,
            'remaining' => bcadd((string) $row->remaining, '0', 2),
            'overdue_count' => $overdueCount,
            'overdue_amount' => $overdueAmount,
            'next' => $next,
            'requires_review' => $requiresReview,
        ];
    }

    public function schedules(SavingsChallenge $challenge, string $filter, string $today): LengthAwarePaginator
    {
        $query = $challenge->schedules();

        match ($filter) {
            'paid' => $query->where('expected_amount', '>', 0)->whereColumn('paid_amount', 'expected_amount'),
            'outstanding' => $query->outstanding(),
            'overdue' => $challenge->status->canSubmitPayment()
                ? $query->overdue($today)
                : $query->whereRaw('1 = 0'),
            default => $query,
        };

        return $query->orderBy('period_number')->orderBy('id')
            ->paginate(20, ['*'], 'schedule_page')->withQueryString()->fragment('schedule');
    }

    /** Display status only. Existing enrollment, payout and payment services remain authoritative. */
    public function state(SavingsChallenge $challenge, User $user, array $schedule, string $verifiedAmount,
        string $remainingAmount, int $pendingCount, bool $hasBlockingPayout, string $today): array
    {
        $accountReady = $user->hasRole('customer') && $user->hasVerifiedEmail()
            && $user->is_active && !$user->must_change_password
            && $user->account_status === 'approved'
            && $user->customerProfile?->kyc_status === 'verified';

        $targetReached = bccomp((string) $challenge->target_amount, '0', 2) > 0
            && bccomp($remainingAmount, '0', 2) === 0;

        $canContribute = $accountReady
            && $challenge->status->canSubmitPayment()
            && !$schedule['requires_review']
            && !$hasBlockingPayout
            && $pendingCount === 0
            && !$targetReached
            && bccomp($remainingAmount, '0', 2) > 0;

        $maturity = $challenge->maturity;
        $acceptance = $challenge->acceptance;
        $confirmed = $maturity !== null && $maturity->isConfirmed()
            && $acceptance !== null
            && (int) $maturity->savings_challenge_acceptance_id === (int) $acceptance->id
            && is_string($maturity->agreement_hash) && is_string($acceptance->agreement_hash)
            && hash_equals($maturity->agreement_hash, $acceptance->agreement_hash)
            && $challenge->end_date !== null && $maturity->maturity_date !== null
            && $maturity->maturity_date->toDateString() >= $challenge->end_date->toDateString();
        // Same conservative calendar boundary as the existing payout assessment.
        $matured = $confirmed && $maturity->maturity_date->toDateString() < $today;

        $completed = $challenge->status->value === 'completed';
        $canAssess = $completed && $matured && $accountReady && !$hasBlockingPayout
            && !$schedule['requires_review'] && $pendingCount === 0
            && $targetReached && bccomp($verifiedAmount, (string) $challenge->target_amount, 2) === 0
            && $schedule['total'] > 0 && $schedule['paid'] === $schedule['total']
            && (bool) config('payouts.requests_enabled');

        return [
            'account_ready' => $accountReady,
            'target_reached' => $targetReached,
            'can_contribute' => $canContribute,
            'maturity_confirmed' => $confirmed,
            'maturity_reached' => $matured,
            'can_assess' => $canAssess,
        ];
    }

    public function scheduleStatus(SavingsSchedule $schedule, bool $acceptsContributions, string $today): string
    {
        $expected = (string) $schedule->expected_amount;
        $paid = (string) $schedule->paid_amount;
        if (bccomp($expected, '0', 2) <= 0 || bccomp($paid, '0', 2) < 0 || bccomp($paid, $expected, 2) > 0) {
            return 'Requires review';
        }
        if (bccomp($paid, $expected, 2) === 0) {
            return 'Paid';
        }
        if (!$acceptsContributions) {
            return 'Unpaid';
        }
        if ($schedule->due_date->toDateString() < $today) {
            return 'Overdue';
        }
        if ($schedule->due_date->toDateString() === $today) {
            return 'Due today';
        }
        return bccomp($paid, '0', 2) > 0 ? 'Partially paid' : 'Upcoming';
    }
}
