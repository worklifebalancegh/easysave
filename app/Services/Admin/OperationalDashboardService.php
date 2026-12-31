<?php

namespace App\Services\Admin;

use App\Models\CustomerLedgerEntry;
use App\Models\FinancialReconciliationException;
use App\Enums\SavingsPayoutStatus;
use Illuminate\Database\Eloquent\Builder;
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
        CarbonImmutable $to,
        string $group = 'auto'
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

        $group = $group === 'auto' ? ((int) $start->diffInDays($end) <= 31 ? 'day' : 'month') : $group;
        abort_unless(in_array($group, ['day', 'week', 'month'], true), 422);

        $data = [
            'group' => $group,
            'liability_breakdown' => null,
            'payouts' => null,
            'finance_exceptions' => null,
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
                $end,
                $group
            );

            $data['recentCustomers'] = $this->customerQuery()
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
                'parameters' => ['monitor' => 'ending_30_days'],
            ];
        }

        if ($data['savings'] !== null) {
            $monitoring = app(SavingsMonitoringService::class);
            $monitors = [
                'overdue' => 'Overdue active challenges',
                'fully_funded' => 'Fully funded — completion review',
                'exceptions' => 'Savings schedule exceptions',
            ];
            if ($actor->can('savings-maturity.view')) {
                $monitors['maturity_review'] = 'Past end — maturity review';
                if ($actor->can('savings-payouts.view')) {
                    $monitors['matured_no_payout'] = 'Completed, past maturity — no blocking payout';
                }
            }
            foreach ($monitors as $monitor => $label) {
                $data['queues'][] = [
                    'label' => $label,
                    'count' => $monitoring->applyMonitor(SavingsChallenge::query(), $monitor, $today->toDateString())->count(),
                    'route' => 'admin.savings-challenges.index',
                    'parameters' => ['monitor' => $monitor],
                ];
            }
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

            $data['liability_breakdown'] = $this->liabilityBreakdown();
            // Keep the established key for consumers; this is the savings subledger only.
            $data['liability'] = $data['liability_breakdown']['savings'];
        }

        if ($actor->can('finance.ledger.view')) {

            $data['contributions'] = $this->contributionMetrics($start, $end, $group);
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

        if ($actor->can('savings-payouts.view')) {
            $data['payouts'] = $this->payoutMetrics($start, $end);
            foreach (['requested', 'reviewed', 'authorized', 'approved', 'processing', 'exception'] as $status) {
                $data['queues'][] = [
                    'label' => 'Payouts: '.SavingsPayoutStatus::from($status)->label(),
                    'count' => $data['payouts']['statuses'][$status]['count'],
                    'route' => 'admin.savings-payouts.index',
                    'parameters' => ['status' => $status],
                ];
            }
        }

        if ($actor->can('finance.reconciliation.view')) {
            $data['finance_exceptions'] = [];
            foreach (['open', 'investigating', 'pending_approval'] as $status) {
                $count = FinancialReconciliationException::query()->where('status', $status)->count();
                $data['finance_exceptions'][$status] = $count;
                $data['queues'][] = [
                    'label' => 'Financial exceptions: '.str_replace('_', ' ', $status),
                    'count' => $count,
                    'route' => 'admin.finance.exceptions.index',
                    'parameters' => ['status' => $status],
                ];
            }
        }

        return $data;
    }

    private function customerQuery(): Builder
    {
        return User::role('customer')->whereDoesntHave(
            'roles', fn ($query) => $query->where('name', 'admin')
        );
    }

    private function customerMetrics(
        CarbonImmutable $start,
        CarbonImmutable $end,
        string $group
    ): array {

        $customers = $this->customerQuery();

        $profiles = CustomerProfile::query()
            ->whereHas(
                'user',
                fn ($query) => $query->role('customer')->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'admin'))
            );

        $registrations = (clone $customers)->where('created_at', '>=', $start)->where('created_at', '<', $end);
        $daily = (clone $registrations)->selectRaw('DATE(created_at) AS report_day, COUNT(*) AS total')->groupBy('report_day')->toBase()->get();

        $chart = $this->series($daily, $start, $end, $group, 0);

        return [
            'chart' => $chart,
            'total_customers' => (clone $customers)->count(),

            'new_customers' => array_sum(array_map(fn ($item) => (int) $item['amount'], $chart)),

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
                    fn ($query) => $query->role('customer')->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'admin'))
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

    /**
     * Current posted balances, not available cash. One SQL statement gives
     * a consistent read of the two amounts even while a payout is posting.
     */
    private function liabilityBreakdown(): array
    {
        $signed = "COALESCE(SUM(CASE WHEN side = 'credit' THEN amount WHEN side = 'debit' THEN -amount ELSE 0 END), 0)";
        $account = DB::table('ledger_accounts')->where('code', '2003');
        $valid = (clone $account)->where('currency', 'GHS')->where('type', 'liability');
        $row = DB::query()
            ->selectSub(DB::table('customer_ledger_entries')->selectRaw($signed), 'savings')
            ->selectSub((clone $account)->selectRaw('COUNT(*)'), 'account_count')
            ->selectSub((clone $valid)->selectRaw('COUNT(*)'), 'valid_count')
            ->selectSub(DB::table('ledger_entries')->whereIn('ledger_account_id', $valid->select('id'))->selectRaw($signed), 'payable')
            ->first();

        $savings = bcadd((string) $row->savings, '0', 2);
        $payable = ((int) $row->account_count === 1 && (int) $row->valid_count === 1)
            ? bcadd((string) $row->payable, '0', 2) : null;

        return [
            'savings' => $savings,
            'withdrawals_payable' => $payable,
            'combined' => $payable === null ? null : bcadd($savings, $payable, 2),
        ];
    }

    private function contributionMetrics(CarbonImmutable $start, CarbonImmutable $end, string $group): array
    {
        $entries = CustomerLedgerEntry::query()
            ->where('entry_type', 'contribution')
            ->where('side', 'credit')
            ->where('posted_at', '>=', $start)
            ->where('posted_at', '<', $end);
        $daily = (clone $entries)->selectRaw('DATE(posted_at) AS report_day, SUM(amount) AS total')
            ->groupBy('report_day')->toBase()->get();

        $chart = $this->series($daily, $start, $end, $group, 2);
        return [
            'gross_amount' => array_reduce($chart, fn ($sum, $item) => bcadd($sum, $item['amount'], 2), '0.00'),
            'posting_count' => (clone $entries)->count(),
            'contributing_customers' => (clone $entries)->distinct()->count('user_id'),
            'chart' => $chart,
        ];
    }

    /**
     * Aggregate daily SQL results into calendar buckets using decimal arithmetic.
     * Weekly buckets start Monday; first/last buckets are clipped by the query.
     * DB connection/reporting timestamps must be UTC (Accra is UTC).
     */
    private function series(iterable $daily, CarbonImmutable $start, CarbonImmutable $end, string $group, int $scale): array
    {
        $bucket = static fn (CarbonImmutable $day) => match ($group) {
            'week' => $day->startOfWeek(\Carbon\CarbonInterface::MONDAY),
            'month' => $day->startOfMonth(),
            default => $day->startOfDay(),
        };
        $totals = [];
        foreach ($daily as $row) {
            $key = $bucket(CarbonImmutable::parse($row->report_day, 'UTC'))->toDateString();
            $totals[$key] = bcadd($totals[$key] ?? '0', (string) $row->total, $scale);
        }
        $result = [];
        for ($cursor = $bucket($start); $cursor->lt($end); $cursor = match ($group) {
            'week' => $cursor->addWeek(),
            'month' => $cursor->addMonth(),
            default => $cursor->addDay(),
        }) {
            $key = $cursor->toDateString();
            $result[] = [
                'key' => $key,
                'label' => $group === 'month' ? $cursor->format('M Y')
                    : ($group === 'week' ? 'Wk '.$cursor->format('d M Y') : $cursor->format('d M')),
                'amount' => $totals[$key] ?? bcadd('0', '0', $scale),
            ];
        }
        return $result;
    }

    private function payoutMetrics(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $requests = DB::table('savings_payout_requests')->where('currency', 'GHS');
        $grouped = (clone $requests)->selectRaw('status, COUNT(*) AS total, SUM(net_amount) AS amount')
            ->groupBy('status')->get()->keyBy('status');
        $statuses = [];
        foreach (SavingsPayoutStatus::cases() as $status) {
            $row = $grouped->get($status->value);
            $statuses[$status->value] = [
                'label' => $status->label(),
                'count' => (int) ($row->total ?? 0),
                'amount' => bcadd((string) ($row->amount ?? '0'), '0', 2),
            ];
        }
        $new = (clone $requests)->where('requested_at', '>=', $start)->where('requested_at', '<', $end);
        $settled = DB::table('savings_payout_postings')
            ->where('currency', 'GHS')->where('posting_type', 'settlement')
            ->where('posted_at', '>=', $start)->where('posted_at', '<', $end);

        $outstanding = (clone $requests)->whereIn('status', [
            'requested', 'under_review', 'reviewed', 'authorized', 'approved', 'processing', 'exception',
        ]);

        return [
            'statuses' => $statuses,
            'outstanding_count' => (clone $outstanding)->count(),
            'outstanding_amount' => bcadd((string) (clone $outstanding)->sum('net_amount'), '0', 2),
            'requested_count' => (clone $new)->count(),
            'requested_amount' => bcadd((string) (clone $new)->sum('net_amount'), '0', 2),
            'settled_count' => (clone $settled)->count(),
            'settled_amount' => bcadd((string) (clone $settled)->sum('amount'), '0', 2),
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
