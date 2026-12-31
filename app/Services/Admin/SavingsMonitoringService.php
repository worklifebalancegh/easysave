<?php

namespace App\Services\Admin;

use App\Models\SavingsChallenge;
use Illuminate\Database\Eloquent\Builder;

class SavingsMonitoringService
{
    public const MONITORS = [
        'all' => 'All Challenges',
        'enrollment' => 'Pending Enrollment',
        'first_payment' => 'Awaiting First Payment',
        'overdue' => 'Overdue Contributions',
        'fully_funded' => 'Fully Funded — Awaiting Completion Review',
        'ending_7_days' => 'Ending Within 7 Days',
        'ending_30_days' => 'Ending Within 30 Days',
        'past_end' => 'Past Scheduled End',
        'maturity_review' => 'Past End — Maturity Review Needed',
        'matured_no_payout' => 'Completed — Maturity Passed, No Blocking Payout',
        'exceptions' => 'Savings Exceptions',
    ];

    public function query(array $filters = [], bool $withMaturity = false): Builder
    {
        $today = today('Africa/Accra')->toDateString();

        $query = SavingsChallenge::query()
            ->with([
                'user:id,name,email,phone',
                'product' => fn ($product) => $product->withTrashed()->select('id', 'name', 'code'),
            ])
            ->withCount([
                'schedules',

                'schedules as overdue_installments_count' =>
                    fn ($q) => $q->overdue($today),
            ])
            ->withSum(
                'schedules as scheduled_target',
                'expected_amount'
            )
            ->withSum(
                'schedules as scheduled_paid',
                'paid_amount'
            );

        if ($withMaturity) {
            $query->with('maturity:id,savings_challenge_id,maturity_date,recorded_by,confirmed_by,confirmed_at');
        }

        if (!empty($filters['status'])) {

            $query->where(
                'status',
                $filters['status']
            );
        }

        if (!empty($filters['product_id'])) {

            $query->where(
                'savings_product_id',
                $filters['product_id']
            );
        }

        if (!empty($filters['customer_id'])) {

            $query->where(
                'user_id',
                $filters['customer_id']
            );
        }

        if (!empty($filters['search'])) {

            $search = trim($filters['search']);

            $query->where(function ($q) use ($search) {

                $q->where(
                    'name',
                    'like',
                    "%{$search}%"
                )
                ->orWhere(
                    'challenge_code',
                    'like',
                    "%{$search}%"
                )
                ->orWhereHas(
                    'user',
                    function ($user) use ($search) {

                        $user->where(function ($u) use ($search) {

                            $u->where(
                                'name',
                                'like',
                                "%{$search}%"
                            )
                            ->orWhere(
                                'email',
                                'like',
                                "%{$search}%"
                            )
                            ->orWhere(
                                'phone',
                                'like',
                                "%{$search}%"
                            );
                        });
                    }
                );
            });
        }

        $this->applyMonitor($query, $filters['monitor'] ?? 'all', $today);

        match ($filters['sort'] ?? 'newest') {

            'oldest' => $query->oldest('id'),

            'ending' => $query
                ->orderBy('end_date')
                ->orderBy('id'),

            'target' => $query
                ->orderByDesc('target_amount')
                ->orderByDesc('id'),

            default => $query->latest('id'),
        };

        return $query;
    }

    /**
     * Shared predicates for operation-centre counts and challenge drill-downs.
     * These are work queues, not completion or payout authorization checks.
     */
    public function applyMonitor(Builder $query, string $monitor, string $today): Builder
    {
        return match ($monitor) {
            'enrollment' => $query->where('status', 'pending'),
            'first_payment' => $query->where('status', 'pending_payment'),
            'overdue' => $query->overdue($today),
            'fully_funded' => $query->fullyFunded(),
            'ending_7_days' => $query->endingWithin(7, $today),
            'ending_30_days' => $query->endingWithin(30, $today),
            'past_end' => $query->pastScheduledEnd($today),
            'maturity_review' => $query
                ->whereIn('status', ['active', 'completed'])
                ->where('end_date', '<', $today)
                ->whereDoesntHave('maturity', fn ($maturity) =>
                    $this->confirmedMaturityRecord($maturity)),
            'matured_no_payout' => $query
                ->where('status', 'completed')
                ->whereHas('maturity', fn ($maturity) =>
                    $this->confirmedMaturityRecord($maturity)
                        ->where('maturity_date', '<', $today))
                ->whereDoesntHave('blockingPayoutRequest'),
            'exceptions' => $this->applyExceptionFilter($query),
            default => $query,
        };
    }

    private function confirmedMaturityRecord(Builder $maturity): Builder
    {
        return $maturity
            ->whereNotNull('confirmed_at')
            ->whereNotNull('confirmed_by')
            ->whereColumn('recorded_by', '!=', 'confirmed_by')
            ->whereColumn('maturity_date', '>=', 'savings_challenges.end_date');
    }

    public function applyExceptionFilter(
        Builder $query
    ): Builder {

        return $query
            ->whereIn('status', [
                'pending',
                'pending_payment',
                'active',
                'completed',
                'suspended',
            ])
            ->where(function ($q) {

                $q->whereDoesntHave('schedules')

                    ->orWhere('target_amount', '<=', 0)

                    ->orWhere('total_contributed', '<', 0)

                    ->orWhereColumn(
                        'total_contributed',
                        '>',
                        'target_amount'
                    )

                    ->orWhereHas(
                        'schedules',
                        function ($schedule) {

                            $schedule->where(function ($s) {

                                $s->where(
                                    'expected_amount',
                                    '<=',
                                    0
                                )
                                ->orWhere(
                                    'paid_amount',
                                    '<',
                                    0
                                )
                                ->orWhereColumn(
                                    'paid_amount',
                                    '>',
                                    'expected_amount'
                                );
                            });
                        }
                    )

                    ->orWhereRaw('
                        savings_challenges.target_amount != (
                            SELECT COALESCE(
                                SUM(ss.expected_amount),
                                0
                            )
                            FROM savings_schedules ss
                            WHERE ss.savings_challenge_id =
                                savings_challenges.id
                        )
                    ')

                    ->orWhereRaw('
                        savings_challenges.total_contributed != (
                            SELECT COALESCE(
                                SUM(ss.paid_amount),
                                0
                            )
                            FROM savings_schedules ss
                            WHERE ss.savings_challenge_id =
                                savings_challenges.id
                        )
                    ');
            });
    }

    public function challengeSummary(
        SavingsChallenge $challenge
    ): array {

        $today = today('Africa/Accra')->toDateString();

        $schedule = $challenge->schedules()
            ->selectRaw('
                COUNT(*) as installments,
                COALESCE(SUM(expected_amount), 0)
                    as expected,
                COALESCE(SUM(paid_amount), 0)
                    as paid,
                SUM(CASE
                    WHEN paid_amount >= expected_amount
                        AND expected_amount > 0
                    THEN 1 ELSE 0
                END) as funded_installments
            ')
            ->toBase()
            ->first();

        $overdue = $challenge->schedules()
            ->overdue($today)
            ->selectRaw('
                COUNT(*) as installments,
                COALESCE(
                    SUM(expected_amount - paid_amount),
                    0
                ) as amount
            ')
            ->toBase()
            ->first();

        $next = $challenge->schedules()
            ->outstanding()
            ->orderBy('due_date')
            ->orderBy('period_number')
            ->first();

        return [
            'installments' =>
                (int) $schedule->installments,

            'funded_installments' =>
                (int) $schedule->funded_installments,

            'scheduled_target' => bcadd(
                (string) $schedule->expected,
                '0',
                2
            ),

            'scheduled_paid' => bcadd(
                (string) $schedule->paid,
                '0',
                2
            ),

            'overdue_installments' =>
                (int) $overdue->installments,

            'overdue_amount' => bcadd(
                (string) $overdue->amount,
                '0',
                2
            ),

            'next_outstanding' => $next,

            'funding_progress' =>
                $challenge->funding_progress,

            'remaining_target' =>
                $challenge->remaining_target,

            'fully_funded' =>
                SavingsChallenge::query()
                    ->whereKey($challenge->id)
                    ->fullyFunded()
                    ->exists(),

            'has_exception' =>
                $this->applyExceptionFilter(
                    SavingsChallenge::query()
                        ->whereKey($challenge->id)
                )->exists(),
        ];
    }




    public function allocationExceptions()
    {
        return \Illuminate\Support\Facades\DB::table(
            'payments as p'
        )
            ->leftJoin(
                'savings_challenges as sc',
                'sc.id',
                '=',
                'p.savings_challenge_id'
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
            ->where('p.status', 'approved')
            ->where('p.currency', 'GHS')
            ->selectRaw('
                p.id,
                p.payment_code,
                p.user_id,
                p.savings_challenge_id,
                p.amount,

                COALESCE(SUM(ca.amount), 0)
                    as allocated_amount,

                COUNT(ca.id) as allocation_count,

                SUM(CASE
                    WHEN ca.id IS NOT NULL
                        AND (
                            ss.id IS NULL
                            OR ss.savings_challenge_id
                                != p.savings_challenge_id
                            OR ca.amount <= 0
                        )
                    THEN 1 ELSE 0
                END) as invalid_allocations,

                CASE
                    WHEN sc.id IS NULL
                        OR sc.user_id != p.user_id
                    THEN 1 ELSE 0
                END as ownership_mismatch
            ')
            ->groupBy(
                'p.id',
                'p.payment_code',
                'p.user_id',
                'p.savings_challenge_id',
                'p.amount',
                'sc.id',
                'sc.user_id'
            )
            ->havingRaw('
                COUNT(ca.id) = 0
                OR COALESCE(SUM(ca.amount), 0) != p.amount
                OR invalid_allocations > 0
                OR ownership_mismatch > 0
            ');
    }





}
