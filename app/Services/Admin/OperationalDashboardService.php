<?php

namespace App\Services\Admin;

use App\Models\CustomerLedgerEntry;
use App\Models\CustomerProfile;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\SavingsSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperationalDashboardService
{
    public function overview(
        User $actor,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {

        abort_unless(
            $actor->can('admin.dashboard.view'),
            403
        );

        $today = CarbonImmutable::today('Africa/Accra');

        // Inclusive start, exclusive end.
        // Database timestamps are assumed to be stored in UTC.

        $start = $from->startOfDay()->utc();

        $end = $to->addDay()->startOfDay()->utc();

        $data = [
            'customers' => null,
            'savings' => null,
            'payments' => null,
            'liability' => null,
            'contributions' => null,
            'support' => null,
            'products' => collect(),
            'recentCustomers' => collect(),
            'queues' => [],
        ];

        /*
        |--------------------------------------------------------------------------
        | Customer Management
        |--------------------------------------------------------------------------
        */

        if ($actor->can('customers.view')) {

            $data['customers'] = $this->customerMetrics(
                $start,
                $end
            );

            $data['recentCustomers'] = User::role('customer')
                ->with('customerProfile')
                ->latest('created_at')
                ->latest('id')
                ->limit(8)
                ->get();

            $data['queues'][] = [
                'label' => 'Pending account approvals',
                'count' => $data['customers']['pending_accounts'],
                'route' => 'admin.customers.index',
                'parameters' => ['status' => 'pending'],
            ];

            $data['queues'][] = [
                'label' => 'Pending identity verification',
                'count' => $data['customers']['pending_kyc'],
                'route' => 'admin.customers.index',
                'parameters' => ['kyc' => 'pending'],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Savings Management
        |--------------------------------------------------------------------------
        */

        if ($actor->can('savings-challenges.view')) {

            $data['savings'] = $this->savingsMetrics($today);

            $data['products'] = $this->productPerformance();

            $data['queues'][] = [
                'label' => 'Savings enrollment awaiting review',
                'count' => $data['savings']['pending_challenges'],
                'route' => 'admin.savings-challenges.index',
                'parameters' => ['status' => 'pending'],
            ];

            $data['queues'][] = [
                'label' => 'Challenges awaiting first contribution',
                'count' => $data['savings']['pending_payment'],
                'route' => 'admin.savings-challenges.index',
                'parameters' => ['status' => 'pending_payment'],
            ];

            $data['queues'][] = [
                'label' => 'Active challenges ending within 30 days',
                'count' => $data['savings']['upcoming_end_dates'],
                'route' => 'admin.savings-challenges.index',
                'parameters' => ['status' => 'active'],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Payment Management
        |--------------------------------------------------------------------------
        */

        if ($actor->can('payments.view')) {

            $data['payments'] = $this->paymentMetrics();

            $data['queues'][] = [
                'label' => 'Payments awaiting processing',
                'count' => $data['payments']['pending_count'],
                'route' => 'admin.payments.index',
                'parameters' => ['status' => 'pending'],
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Financial Management
        |--------------------------------------------------------------------------
        */

        if ($actor->can('finance.customer-balances.view')) {

            $data['liability'] = $this->customerLiability();
        }

        if ($actor->can('finance.ledger.view')) {

            $data['contributions'] = $this->contributionMetrics(
                $start,
                $end
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Customer Support
        |--------------------------------------------------------------------------
        */

        if (
            $actor->can('support.tickets.view')
            && Schema::hasTable('support_tickets')
        ) {

            $data['support'] = $this->supportMetrics();

            $data['queues'][] = [
                'label' => 'Urgent unresolved support tickets',
                'count' => $data['support']['urgent'],
                'route' => 'admin.support.index',
                'parameters' => ['priority' => 'urgent'],
            ];
        }

        return $data;
    }

    private function customerMetrics(
        CarbonImmutable $start,
        CarbonImmutable $end
    ): array {

        $customers = User::role('customer');

        $profiles = CustomerProfile::query()
            ->whereHas(
                'user',
                fn ($query) => $query->role('customer')
            );

        return [
            'total_customers' => (clone $customers)->count(),

            'new_customers' => (clone $customers)
                ->where('created_at', '>=', $start)
                ->where('created_at', '<', $end)
                ->count(),

            'pending_accounts' => (clone $customers)
                ->where('account_status', 'pending')
                ->count(),

            'approved_accounts' => (clone $customers)
                ->where('account_status', 'approved')
                ->count(),

            'pending_kyc' => (clone $profiles)
                ->where('kyc_status', 'pending')
                ->count(),

            'verified_kyc' => (clone $profiles)
                ->where('kyc_status', 'verified')
                ->count(),
        ];
    }

    private function savingsMetrics(
        CarbonImmutable $today
    ): array {

        $challenges = SavingsChallenge::query();

        $active = (clone $challenges)
            ->where('status', 'active');

        $fundable = (clone $challenges)
            ->whereIn('status', [
                'pending_payment',
                'active',
            ]);

        $targets = (clone $fundable)
            ->selectRaw('
                COALESCE(SUM(target_amount), 0) AS target,
                COALESCE(SUM(total_contributed), 0) AS funded,
                COALESCE(SUM(
                    CASE
                        WHEN target_amount > total_contributed
                        THEN target_amount - total_contributed
                        ELSE 0
                    END
                ), 0) AS outstanding
            ')
            ->first();

        $overdue = SavingsSchedule::query()
            ->whereIn(
                'savings_challenge_id',
                (clone $active)->select('id')
            )
            ->where('due_date', '<', $today->toDateString())
            ->whereColumn('paid_amount', '<', 'expected_amount');

        return [
            'total_challenges' => (clone $challenges)->count(),

            'active_challenges' => (clone $active)->count(),

            'active_savers' => (clone $active)
                ->whereHas(
                    'user',
                    fn ($query) => $query->role('customer')
                )
                ->distinct()
                ->count('user_id'),

            'pending_challenges' => (clone $challenges)
                ->where('status', 'pending')
                ->count(),

            'pending_payment' => (clone $challenges)
                ->where('status', 'pending_payment')
                ->count(),

            'completed_challenges' => (clone $challenges)
                ->where('status', 'completed')
                ->count(),

            'suspended_challenges' => (clone $challenges)
                ->where('status', 'suspended')
                ->count(),

            'target_amount' => bcadd(
                (string) $targets->target, '0', 2
            ),

            'funded_amount' => bcadd(
                (string) $targets->funded, '0', 2
            ),

            'outstanding_target' => bcadd(
                (string) $targets->outstanding, '0', 2
            ),

            'overdue_schedules' => (clone $overdue)->count(),

            'overdue_challenges' => (clone $overdue)
                ->distinct()
                ->count('savings_challenge_id'),

            'upcoming_end_dates' => (clone $active)
                ->whereBetween('end_date', [
                    $today->toDateString(),
                    $today->addDays(30)->toDateString(),
                ])
                ->count(),

            'past_end_dates' => (clone $active)
                ->where('end_date', '<', $today->toDateString())
                ->count(),
        ];
    }

    private function paymentMetrics(): array
    {
        $pending = Payment::query()
            ->where('status', 'pending')
            ->where('currency', 'GHS');

        return [
            'pending_count' => (clone $pending)->count(),

            'pending_amount' => bcadd(
                (string) (clone $pending)->sum('amount'),
                '0',
                2
            ),
        ];
    }

    private function customerLiability(): string
    {
        $balance = CustomerLedgerEntry::query()
            ->selectRaw("
                COALESCE(SUM(
                    CASE
                        WHEN side = 'credit' THEN amount
                        WHEN side = 'debit' THEN -amount
                        ELSE 0
                    END
                ), 0) AS balance
            ")
            ->first();

        return bcadd(
            (string) $balance->balance,
            '0',
            2
        );
    }

    private function contributionMetrics(
        CarbonImmutable $start,
        CarbonImmutable $end
    ): array {

        $entries = CustomerLedgerEntry::query()
            ->where('entry_type', 'contribution')
            ->where('side', 'credit')
            ->where('posted_at', '>=', $start)
            ->where('posted_at', '<', $end);

        $total = bcadd(
            (string) (clone $entries)->sum('amount'),
            '0',
            2
        );

        $days = (int) $start->diffInDays($end);

        // Daily reporting for short periods,
        // monthly reporting for longer periods.

        $format = $days <= 31 ? 'Y-m-d' : 'Y-m';

        $sqlFormat = $days <= 31
            ? '%Y-%m-%d'
            : '%Y-%m';

        $aggregates = (clone $entries)
            ->selectRaw(
                'DATE_FORMAT(posted_at, ?) AS bucket,
                 SUM(amount) AS total',
                [$sqlFormat]
            )
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->keyBy('bucket');

        $cursor = $days <= 31
            ? $start
            : $start->startOfMonth();

        $chart = [];

        while ($cursor->lessThan($end)) {

            $key = $cursor->format($format);

            $chart[] = [
                'key' => $key,

                'label' => $days <= 31
                    ? $cursor->format('d M')
                    : $cursor->format('M Y'),

                'amount' => bcadd(
                    (string) (
                        $aggregates->get($key)?->total ?? '0'
                    ),
                    '0',
                    2
                ),
            ];

            $cursor = $days <= 31
                ? $cursor->addDay()
                : $cursor->addMonth();
        }

        return [
            'gross_amount' => $total,

            'posting_count' => (clone $entries)->count(),

            'contributing_customers' => (clone $entries)
                ->distinct()
                ->count('user_id'),

            'chart' => $chart,
        ];
    }

    private function productPerformance()
    {
        return DB::table('savings_challenges as challenges')
            ->leftJoin(
                'savings_products as products',
                'products.id',
                '=',
                'challenges.savings_product_id'
            )
            ->whereIn('challenges.status', [
                'pending_payment',
                'active',
            ])
            ->selectRaw('
                challenges.savings_product_id AS product_id,
                products.name AS product_name,
                products.code AS product_code,
                COUNT(*) AS challenge_count,
                SUM(challenges.target_amount) AS target_amount,
                SUM(challenges.total_contributed) AS funded_amount
            ')
            ->groupBy(
                'challenges.savings_product_id',
                'products.name',
                'products.code'
            )
            ->orderByDesc('challenge_count')
            ->orderBy('product_id')
            ->limit(10)
            ->get();
    }

    private function supportMetrics(): array
    {
        $tickets = DB::table('support_tickets')
            ->whereIn('status', [
                'open',
                'in_progress',
                'awaiting_customer',
            ]);

        return [
            'unresolved' => (clone $tickets)->count(),

            'urgent' => (clone $tickets)
                ->where('priority', 'urgent')
                ->count(),

            'unassigned' => (clone $tickets)
                ->whereNull('assigned_to')
                ->count(),
        ];
    }
}
