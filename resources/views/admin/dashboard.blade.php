
@extends('layouts.admin')

@section('title', 'Management Dashboard')
@section('page_heading', 'Management Dashboard')

@section('content')

@php
    $customers = $dashboard['customers'];
    $savings = $dashboard['savings'];
    $payments = $dashboard['payments'];
    $liability = $dashboard['liability'];
    $contributions = $dashboard['contributions'];
    $support = $dashboard['support'];

    // Format decimal money values without converting
    // large financial amounts to floating point.

    $money = static function ($amount): string {

        $decimal = bcadd((string) $amount, '0', 2);

        [$whole, $fraction] = explode('.', $decimal);

        return preg_replace(
            '/\B(?=(\d{3})+(?!\d))/',
            ',',
            $whole
        ) . '.' . $fraction;
    };
@endphp

<div class="space-y-6">

    {{-- Dashboard header --}}

    <div class="flex flex-wrap items-start
                justify-between gap-4">

        <div>

            <h2 class="text-2xl font-bold text-slate-900">

                Welcome back, {{ auth()->user()->name }}

            </h2>

            <p class="mt-1 text-sm text-slate-500">

                Monitor EasySaveGH's business performance
                and daily operations.

            </p>

            <p class="mt-2 text-xs text-slate-400">

                Updated:
                {{ $generatedAt->format('d M Y, H:i') }} GMT

            </p>

        </div>

        <a href="{{ request()->fullUrl() }}"
           class="rounded-xl border border-slate-200
                  bg-white px-4 py-2 text-sm font-semibold">

            Refresh Dashboard

        </a>

    </div>

    {{-- Reporting period --}}

    <section class="rounded-2xl border border-slate-200
                    bg-white p-5 shadow-sm">

        <form method="GET"
              action="{{ route('admin.dashboard') }}"
              x-data="{ period: @js($period) }"
              class="flex flex-wrap items-end gap-3">

            <div>

                <label for="period"
                       class="mb-2 block text-xs font-semibold">

                    Reporting Period

                </label>

                <select id="period"
                        name="period"
                        x-model="period"
                        class="rounded-xl border-slate-300 text-sm">

                    @foreach([
                        'today' => 'Today',
                        '7_days' => 'Last 7 Days',
                        '30_days' => 'Last 30 Days',
                        'this_month' => 'This Month',
                        'this_year' => 'This Year',
                        'custom' => 'Custom Date Range',
                    ] as $key => $label)

                        <option value="{{ $key }}"
                            @selected($period === $key)>

                            {{ $label }}

                        </option>

                    @endforeach

                </select>

            </div>

            <div x-show="period === 'custom'" x-cloak>

                <label for="from"
                       class="mb-2 block text-xs font-semibold">

                    From

                </label>

                <input type="date"
                       id="from"
                       name="from"
                       value="{{ $from->toDateString() }}"
                       max="{{ now('Africa/Accra')->toDateString() }}"
                       :disabled="period !== 'custom'"
                       :required="period === 'custom'"
                       class="rounded-xl border-slate-300 text-sm">

            </div>

            <div x-show="period === 'custom'" x-cloak>

                <label for="to"
                       class="mb-2 block text-xs font-semibold">

                    To

                </label>

                <input type="date"
                       id="to"
                       name="to"
                       value="{{ $to->toDateString() }}"
                       max="{{ now('Africa/Accra')->toDateString() }}"
                       :disabled="period !== 'custom'"
                       :required="period === 'custom'"
                       class="rounded-xl border-slate-300 text-sm">

            </div>

            <button class="rounded-xl bg-emerald-700
                           px-5 py-2.5 text-sm
                           font-semibold text-white">

                Apply Filter

            </button>

        </form>

        @if($errors->any())

            <div class="mt-4 rounded-xl bg-red-50
                        p-4 text-sm text-red-700">

                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach

            </div>

        @endif

        <p class="mt-4 text-xs text-slate-500">

            Date filters apply to registrations and contribution
            performance. Balances, challenge statuses and
            operational queues reflect the current position.

        </p>

    </section>

    {{-- Financial overview --}}

    @if($liability !== null)

        <section class="rounded-2xl bg-emerald-900
                        p-6 text-white shadow-sm">

            <p class="text-sm text-emerald-200">

                Total Customer Savings Liability

            </p>

            <h2 class="mt-3 break-words text-3xl
                       font-bold md:text-4xl">

                GHS {{ $money($liability) }}

            </h2>

            <p class="mt-2 text-xs text-emerald-200">

                Net customer subledger balance.
                This is not company revenue or available cash.

            </p>

            @if(bccomp($liability, '0', 2) < 0)

                <div class="mt-4 rounded-xl bg-red-100
                            p-4 text-sm font-semibold text-red-800">

                    Negative aggregate savings liability detected.
                    Refer to the finance team for investigation.

                </div>

            @endif

            <a href="{{ route('admin.finance.customers') }}"
               class="mt-5 inline-flex rounded-xl
                      bg-white px-4 py-2 text-sm
                      font-semibold text-emerald-900">

                View Customer Balances &rarr;

            </a>

        </section>

    @endif

    {{-- Key performance indicators --}}

    <div class="grid grid-cols-1 gap-4
                sm:grid-cols-2 xl:grid-cols-4">

        @if($customers !== null)

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Registered Customers',
                'value' => number_format(
                    $customers['total_customers']
                ),
                'description' => 'All registered customers',
                'route' => 'admin.customers.index',
            ])

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'New Customers',
                'value' => number_format(
                    $customers['new_customers']
                ),
                'description' => 'Selected reporting period',
            ])

        @endif

        @if($savings !== null)

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Active Savers',
                'value' => number_format(
                    $savings['active_savers']
                ),
                'description' =>
                    'Customers with active challenges',
            ])

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Active Challenges',
                'value' => number_format(
                    $savings['active_challenges']
                ),
                'description' => 'Currently active',
                'route' => 'admin.savings-challenges.index',
                'parameters' => ['status' => 'active'],
            ])

        @endif

        @if($contributions !== null)

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Gross Contributions',
                'value' => 'GHS ' . $money(
                    $contributions['gross_amount']
                ),
                'description' =>
                    'Posted during the selected period',
            ])

        @endif

        @if($payments !== null)

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Pending Payments',
                'value' => number_format(
                    $payments['pending_count']
                ),
                'description' => 'GHS ' . $money(
                    $payments['pending_amount']
                ) . ' awaiting processing',
                'route' => 'admin.payments.index',
                'parameters' => ['status' => 'pending'],
            ])

        @endif

        @if($customers !== null)

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Verified Customers',
                'value' => number_format(
                    $customers['verified_kyc']
                ),
                'description' => 'Customers with verified KYC',
            ])

        @endif

        @if($support !== null)

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Unresolved Support Tickets',
                'value' => number_format(
                    $support['unresolved']
                ),
                'description' =>
                    $support['urgent'] . ' urgent requests',
                'route' => 'admin.support.index',
            ])

        @endif

    </div>

    {{-- Contribution chart and operational queue --}}

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">

        @if($contributions !== null)

            <div class="xl:col-span-2">

                @include(
                    'admin.dashboard.partials.contribution-chart',
                    [
                        'contributions' => $contributions,
                        'money' => $money,
                    ]
                )

            </div>

        @endif

        <div class="{{ $contributions === null
                        ? 'xl:col-span-3'
                        : '' }}">

            @include(
                'admin.dashboard.partials.operational-queue',
                ['queues' => $dashboard['queues']]
            )

        </div>

    </div>

    {{-- Savings performance --}}

    @if($savings !== null)

        @php
            $target = $savings['target_amount'];

            $funded = $savings['funded_amount'];

            $fundingProgress = bccomp($target, '0', 2) > 0
                ? bcmul(
                    bcdiv($funded, $target, 6),
                    '100',
                    1
                )
                : '0.0';
        @endphp

        <section class="rounded-2xl border border-slate-200
                        bg-white p-6 shadow-sm">

            <h3 class="font-bold text-slate-900">

                Current Savings Portfolio

            </h3>

            <p class="mt-1 text-xs text-slate-500">

                Active and first-payment-pending challenges

            </p>

            <div class="mt-6 grid grid-cols-1
                        gap-5 sm:grid-cols-3">

                <div>

                    <p class="text-xs text-slate-500">
                        Total Savings Target
                    </p>

                    <p class="mt-2 text-xl font-bold">

                        GHS {{ $money($target) }}

                    </p>

                </div>

                <div>

                    <p class="text-xs text-slate-500">
                        Recorded Funding
                    </p>

                    <p class="mt-2 text-xl
                              font-bold text-emerald-700">

                        GHS {{ $money($funded) }}

                    </p>

                </div>

                <div>

                    <p class="text-xs text-slate-500">
                        Outstanding Targets
                    </p>

                    <p class="mt-2 text-xl
                              font-bold text-amber-700">

                        GHS {{ $money(
                            $savings['outstanding_target']
                        ) }}

                    </p>

                </div>

            </div>

            <div class="mt-6">

                <div class="flex justify-between
                            text-sm font-semibold">

                    <span>Portfolio Funding Progress</span>

                    <span>{{ $fundingProgress }}%</span>

                </div>

                <div class="mt-3 h-3 overflow-hidden
                            rounded-full bg-slate-100">

                    <div class="h-full rounded-full bg-emerald-600"
                         style="width: {{ min(
                             100,
                             max(0, (float) $fundingProgress)
                         ) }}%">

                    </div>

                </div>

            </div>

            <p class="mt-4 text-xs text-slate-500">

                These are operational savings targets,
                not financial ledger balances.

            </p>

        </section>

        <div class="grid grid-cols-1 gap-4
                    sm:grid-cols-2 xl:grid-cols-4">

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Overdue Installments',
                'value' => number_format(
                    $savings['overdue_schedules']
                ),
                'description' =>
                    number_format($savings['overdue_challenges'])
                    . ' affected active challenges',
            ])

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Upcoming End Dates',
                'value' => number_format(
                    $savings['upcoming_end_dates']
                ),
                'description' =>
                    'Active challenges ending within 30 days',
            ])

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Past Scheduled End Date',
                'value' => number_format(
                    $savings['past_end_dates']
                ),
                'description' =>
                    'Active challenges requiring review',
            ])

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Completed Challenges',
                'value' => number_format(
                    $savings['completed_challenges']
                ),
                'description' =>
                    'Completion status, not payout confirmation',
            ])

        </div>

        @include(
            'admin.dashboard.partials.product-performance',
            [
                'products' => $dashboard['products'],
                'money' => $money,
            ]
        )

    @endif

    {{-- Customer acquisition --}}

    @if($customers !== null)

        @include(
            'admin.dashboard.partials.recent-customers',
            [
                'recentCustomers' =>
                    $dashboard['recentCustomers'],
            ]
        )

    @endif

    {{-- Administrative quick actions --}}

    <section class="rounded-2xl border border-slate-200
                    bg-white p-6 shadow-sm">

        <h3 class="font-bold text-slate-900">
            Quick Administrative Actions
        </h3>

        <div class="mt-5 grid grid-cols-1 gap-3
                    sm:grid-cols-2 xl:grid-cols-4">

            @foreach([
                [
                    'label' => 'Manage Customers',
                    'route' => 'admin.customers.index',
                    'permission' => 'customers.view',
                ],
                [
                    'label' => 'Review Payments',
                    'route' => 'admin.payments.index',
                    'permission' => 'payments.view',
                ],
                [
                    'label' => 'Savings Challenges',
                    'route' => 'admin.savings-challenges.index',
                    'permission' => 'savings-challenges.view',
                ],
                [
                    'label' => 'Savings Products',
                    'route' => 'admin.savings-products.index',
                    'permission' => 'savings-products.manage',
                ],
                [
                    'label' => 'Finance Dashboard',
                    'route' => 'admin.finance.index',
                    'permission' => 'finance.dashboard.view',
                ],
                [
                    'label' => 'Financial Ledger',
                    'route' => 'admin.finance.ledger',
                    'permission' => 'finance.ledger.view',
                ],
                [
                    'label' => 'Receiving Accounts',
                    'route' => 'admin.payment-destinations.index',
                    'permission' => 'payment-destinations.view',
                ],
                [
                    'label' => 'Support Management',
                    'route' => 'admin.support.index',
                    'permission' => 'support.tickets.view',
                ],
            ] as $action)

                @if(
                    auth()->user()->can($action['permission'])
                    && \Illuminate\Support\Facades\Route::has(
                        $action['route']
                    )
                )

                    <a href="{{ route($action['route']) }}"
                       class="flex items-center justify-between
                              gap-3 rounded-xl border
                              border-slate-200 p-4 text-sm
                              font-semibold text-slate-700
                              hover:border-emerald-400
                              hover:bg-emerald-50">

                        {{ $action['label'] }}

                        <span class="text-emerald-700">
                            &rarr;
                        </span>

                    </a>

                @endif

            @endforeach

        </div>

    </section>

</div>

@endsection
