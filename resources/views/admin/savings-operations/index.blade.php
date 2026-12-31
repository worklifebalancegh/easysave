
@extends('layouts.admin')

@section('title', 'Savings Operations')
@section('page_heading', 'Savings Operations Centre')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center
                justify-between gap-4">

        <div>

            <h2 class="text-2xl font-bold">
                Savings Operations Centre
            </h2>

            <p class="mt-1 text-sm text-slate-500">
                Monitor enrollments, contributions and savings performance.
            </p>

        </div>

        <a href="{{ route('admin.savings-challenges.index') }}"
           class="rounded-xl bg-emerald-700
                  px-5 py-3 text-sm font-semibold text-white">

            All Savings Challenges

        </a>

    </div>

    <div class="flex flex-wrap gap-3">
        @can('savings-products.manage')
            <a href="{{ route('admin.savings-products.index') }}" class="rounded-xl border bg-white px-4 py-2 text-sm font-semibold">Manage savings products</a>
        @endcan
        @can('savings-payouts.view')
            <a href="{{ route('admin.savings-payouts.index') }}" class="rounded-xl border bg-white px-4 py-2 text-sm font-semibold">Manage payout requests</a>
        @endcan
    </div>

    @if($summary['product_readiness'] !== null)
        <section class="rounded-2xl border bg-white p-5">
            <h3 class="font-bold">Product availability</h3>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="text-sm text-slate-500">Available for enrollment</p>
                    <p class="text-2xl font-bold">{{ $summary['product_readiness']['available'] }}</p>
                </div>
                <div>
                    <p class="text-sm text-slate-500">Active without a published agreement</p>
                    <p class="text-2xl font-bold text-amber-700">{{ $summary['product_readiness']['active_without_agreement'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-slate-500">Active products without a published agreement are not available to customers for enrollment.</p>
        </section>
    @endif

    {{-- Portfolio overview --}}

    <section class="rounded-2xl bg-emerald-900 p-6 text-white">

        <p class="text-sm text-emerald-200">
            Recorded Funding — Active Challenges
        </p>

        <h3 class="mt-2 text-3xl font-bold">

            GHS {{ number_format(
                $summary['active_funded'],
                2
            ) }}

        </h3>

        <div class="mt-6 grid gap-5 sm:grid-cols-3">

            <div>

                <p class="text-xs text-emerald-200">
                    Active Savings Target
                </p>

                <p class="mt-1 text-lg font-bold">

                    GHS {{ number_format(
                        $summary['active_target'],
                        2
                    ) }}

                </p>

            </div>

            <div>

                <p class="text-xs text-emerald-200">
                    Outstanding Target
                </p>

                <p class="mt-1 text-lg font-bold">

                    GHS {{ number_format(
                        $summary['active_outstanding'],
                        2
                    ) }}

                </p>

            </div>

            <div>

                <p class="text-xs text-emerald-200">
                    Active Savers
                </p>

                <p class="mt-1 text-lg font-bold">

                    {{ number_format(
                        $summary['active_savers']
                    ) }}

                </p>

            </div>

        </div>

        <div class="mt-6">

            <div class="flex justify-between text-xs">

                <span>Portfolio Funding Progress</span>

                <strong>
                    {{ $summary['funding_progress'] }}%
                </strong>

            </div>

            <div class="mt-2 h-3 overflow-hidden
                        rounded-full bg-white/20">

                <div class="h-full rounded-full bg-emerald-300"
                     style="width: {{ min(
                         100,
                         max(
                             0,
                             (float) $summary['funding_progress']
                         )
                     ) }}%">

                </div>

            </div>

        </div>

        <p class="mt-4 text-xs text-emerald-200">

            Operational funding figures only.
            These do not represent available cash
            or total customer financial liability.

        </p>

    </section>


    @if($summary['allocation_exceptions'] !== null)

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">
                Contribution Allocation Integrity
            </h3>

            <p class="mt-3 text-3xl font-bold
                {{ $summary['allocation_exceptions'] > 0
                    ? 'text-red-700'
                    : 'text-emerald-700' }}">

                {{ $summary['allocation_exceptions'] }}

            </p>

            <p class="mt-2 text-sm text-slate-500">

                Approved payments with missing,
                inconsistent or invalid allocation records.

            </p>

            @if($summary['allocation_exceptions'] > 0)

                <p class="mt-3 text-sm text-red-700">

                    Financial investigation required.

                </p>

            @endif

        </section>

    @endif



    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">
            Scheduled Collection Performance
        </h3>

        <div class="mt-5 grid gap-4 sm:grid-cols-3">

            @foreach([
                'Expected To Date' => 'expected_to_date',
                'Funded To Date' => 'funded_to_date',
                'Outstanding To Date' => 'outstanding_to_date',
            ] as $label => $key)

                <div>

                    <p class="text-xs text-slate-500">
                        {{ $label }}
                    </p>

                    <p class="mt-1 font-bold">

                        GHS {{ number_format(
                            $summary['collection'][$key],
                            2
                        ) }}

                    </p>

                </div>

            @endforeach

        </div>

        <div class="mt-5">

            <div class="flex justify-between text-xs">

                <span>Collection Performance</span>

                <strong>
                    {{ $summary['collection']['collection_rate'] }}%
                </strong>

            </div>

            <div class="mt-2 h-3 rounded-full
                        overflow-hidden bg-slate-100">

                <div class="h-full bg-emerald-600"
                     style="width: {{ min(
                         100,
                         max(
                             0,
                             (float)
                             $summary['collection']['collection_rate']
                         )
                     ) }}%">

                </div>

            </div>

        </div>

        <p class="mt-3 text-xs text-slate-500">

            Includes installments due up to today
            across currently active challenges.

        </p>

    </section>



    {{-- Operational queues --}}

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

        @foreach([
            [
                'label' => 'Pending Enrollment',
                'key' => 'pending_enrollment',
                'monitor' => 'enrollment',
            ],
            [
                'label' => 'Awaiting First Payment',
                'key' => 'pending_payment',
                'monitor' => 'first_payment',
            ],
            [
                'label' => 'Active Challenges',
                'key' => 'active_challenges',
                'status' => 'active',
            ],
            [
                'label' => 'Completed Challenges',
                'key' => 'completed_challenges',
                'status' => 'completed',
            ],
            [
                'label' => 'Overdue Challenges',
                'key' => 'overdue_challenges',
                'monitor' => 'overdue',
            ],
            [
                'label' => 'Fully Funded — Awaiting Completion Review',
                'key' => 'fully_funded',
                'monitor' => 'fully_funded',
            ],
            [
                'label' => 'Ending Within 30 Days',
                'key' => 'ending_30_days',
                'monitor' => 'ending_30_days',
            ],
            [
                'label' => 'Savings Exceptions',
                'key' => 'exceptions',
                'monitor' => 'exceptions',
            ],
        ] as $metric)

            <a href="{{ route(
                'admin.savings-challenges.index',
                array_filter([
                    'monitor' => $metric['monitor'] ?? null,
                    'status' => $metric['status'] ?? null,
                ])
            ) }}"
               class="rounded-2xl border bg-white
                      p-5 hover:border-emerald-500">

                <p class="text-xs text-slate-500">
                    {{ $metric['label'] }}
                </p>

                <p class="mt-2 text-3xl font-bold">
                    {{ number_format(
                        $summary[$metric['key']]
                    ) }}
                </p>

                <p class="mt-3 text-xs font-semibold
                          text-emerald-700">
                    View Challenges &rarr;
                </p>

            </a>

        @endforeach

    </div>

    @if($summary['maturity_review'] !== null)
        <section class="rounded-2xl border bg-white p-5">
            <h3 class="font-bold">Maturity and payout follow-up</h3>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <a href="{{ route('admin.savings-challenges.index', ['monitor' => 'maturity_review', 'sort' => 'ending']) }}"
                   class="rounded-xl border p-4 hover:border-emerald-500">
                    <p class="text-sm text-slate-500">Past scheduled end — maturity review needed</p>
                    <p class="mt-2 text-3xl font-bold">{{ $summary['maturity_review'] }}</p>
                    <p class="mt-2 text-xs text-emerald-700">Review challenges &rarr;</p>
                </a>
                @if($summary['matured_no_payout'] !== null)
                    <a href="{{ route('admin.savings-challenges.index', ['monitor' => 'matured_no_payout', 'sort' => 'ending']) }}"
                       class="rounded-xl border p-4 hover:border-emerald-500">
                        <p class="text-sm text-slate-500">Completed — maturity passed, no blocking payout</p>
                        <p class="mt-2 text-3xl font-bold">{{ $summary['matured_no_payout'] }}</p>
                        <p class="mt-2 text-xs text-emerald-700">Review challenges &rarr;</p>
                    </a>
                @endif
            </div>
            <p class="mt-4 text-xs text-slate-500">
                These queues use recorded maturity dates and blocking payout slots. They do not verify agreement evidence, balances or payout eligibility.
                Maturity day itself is excluded; full checks remain in the existing workflows.
            </p>
        </section>
    @endif

    {{-- Overdue and maturity monitoring --}}

    <div class="grid gap-6 lg:grid-cols-2">

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">Overdue Contributions</h3>

            <p class="mt-4 text-xs text-slate-500">
                Total Overdue Scheduled Amount
            </p>

            <p class="mt-2 text-2xl font-bold text-amber-700">

                GHS {{ number_format(
                    $summary['overdue_amount'],
                    2
                ) }}

            </p>

            <p class="mt-3 text-sm text-slate-500">

                {{ number_format(
                    $summary['overdue_installments']
                ) }}

                overdue installments across

                {{ number_format(
                    $summary['overdue_challenges']
                ) }}

                active challenges.

            </p>

            <a href="{{ route(
                'admin.savings-challenges.index',
                ['monitor' => 'overdue']
            ) }}"
               class="mt-5 inline-block rounded-xl border
                      px-4 py-2 text-sm font-semibold">

                Review Overdue Challenges

            </a>

        </section>

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">Maturity Preparation</h3>

            <div class="mt-4 divide-y">

                @foreach([
                    'ending_7_days' => 'Ending Within 7 Days',
                    'ending_30_days' => 'Ending Within 30 Days',
                    'past_scheduled_end' => 'Past Scheduled End',
                ] as $key => $label)

                    <a href="{{ route(
                        'admin.savings-challenges.index',
                        [
                            'monitor' =>
                                $key === 'past_scheduled_end'
                                    ? 'past_end'
                                    : $key,
                            'sort' => 'ending',
                        ]
                    ) }}"
                       class="flex items-center
                              justify-between py-4">

                        <span class="text-sm text-slate-500">
                            {{ $label }}
                        </span>

                        <strong>
                            {{ $summary[$key] }}
                        </strong>

                    </a>

                @endforeach

            </div>

            <p class="mt-3 text-xs text-slate-500">

                Scheduled end dates do not establish
                payout eligibility.

            </p>

        </section>

    </div>

    {{-- Product performance --}}

    <section class="overflow-hidden rounded-2xl border bg-white">

        <div class="border-b p-6">

            <h3 class="font-bold">
                Savings Product Performance
            </h3>

            <p class="mt-1 text-xs text-slate-500">

                Funding performance is calculated
                using active challenges.

            </p>

        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full text-left text-sm">

                <thead class="bg-slate-50 text-xs text-slate-500">

                    <tr>
                        <th class="p-4">Product</th>
                        <th class="p-4">Enrollments</th>
                        <th class="p-4">Active</th>
                        <th class="p-4">Target</th>
                        <th class="p-4">Funded</th>
                        <th class="p-4">Progress</th>
                    </tr>

                </thead>

                <tbody class="divide-y">

                    @forelse($summary['products'] as $product)

                        <tr>

                            <td class="p-4">

                                <a href="{{ route(
                                    'admin.savings-challenges.index',
                                    [
                                        'product_id' =>
                                            $product['product_id'],
                                    ]
                                ) }}"
                                   class="font-semibold text-emerald-700">

                                    {{ $product['name'] }}

                                </a>

                            </td>

                            <td class="p-4">
                                {{ $product['enrollments'] }}
                            </td>

                            <td class="p-4">
                                {{ $product['active_challenges'] }}
                            </td>

                            <td class="whitespace-nowrap p-4">

                                GHS {{ number_format(
                                    $product['target'],
                                    2
                                ) }}

                            </td>

                            <td class="whitespace-nowrap p-4">

                                GHS {{ number_format(
                                    $product['funded'],
                                    2
                                ) }}

                            </td>

                            <td class="min-w-32 p-4">

                                <p class="font-semibold">
                                    {{ $product['progress'] }}%
                                </p>

                                <div class="mt-2 h-2
                                            overflow-hidden rounded-full
                                            bg-slate-100">

                                    <div class="h-full bg-emerald-600"
                                         style="width: {{ min(
                                             100,
                                             max(
                                                 0,
                                                 (float) $product['progress']
                                             )
                                         ) }}%">

                                    </div>

                                </div>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="6"
                                class="p-10 text-center text-slate-500">

                                No savings performance data available.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </section>

    <p class="text-xs text-slate-500">

        Operational reporting date:
        {{ $summary['as_of'] }} — Africa/Accra

    </p>

</div>

@endsection
