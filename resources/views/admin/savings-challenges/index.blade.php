
@extends('layouts.admin')

@section('title', 'Savings Challenges')
@section('page_heading', 'Savings Challenge Management')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center
                justify-between gap-4">

        <div>

            <h2 class="text-2xl font-bold">
                Savings Challenges
            </h2>

            <p class="mt-1 text-sm text-slate-500">
                Review enrollments and monitor customer savings.
            </p>

        </div>

        <a href="{{ route('admin.savings-operations.index') }}"
           class="rounded-xl border px-5 py-3
                  text-sm font-semibold text-emerald-700">

            Savings Operations Centre

        </a>

    </div>

    <form method="GET"
          action="{{ route('admin.savings-challenges.index') }}"
          class="rounded-2xl border bg-white p-5">

        @if(!empty($filters['customer_id']))

            <input type="hidden"
                   name="customer_id"
                   value="{{ $filters['customer_id'] }}">

            <p class="mb-4 text-sm text-emerald-700">
                Filtering Customer #{{ $filters['customer_id'] }}
            </p>

        @endif

        <div class="grid gap-4 md:grid-cols-3 xl:grid-cols-5">

            <div>

                <label class="mb-1 block text-xs font-semibold">
                    Search
                </label>

                <input type="search"
                       name="search"
                       value="{{ request('search') }}"
                       placeholder="Customer or challenge"
                       class="w-full rounded-xl border-slate-300">

            </div>

            <div>

                <label class="mb-1 block text-xs font-semibold">
                    Savings Product
                </label>

                <select name="product_id"
                        class="w-full rounded-xl border-slate-300">

                    <option value="">All Products</option>

                    @foreach($products as $product)

                        <option value="{{ $product->id }}"
                            @selected(
                                (string) request('product_id')
                                === (string) $product->id
                            )>

                            {{ $product->name }}

                        </option>

                    @endforeach

                </select>

            </div>

            <div>

                <label class="mb-1 block text-xs font-semibold">
                    Lifecycle Status
                </label>

                <select name="status"
                        class="w-full rounded-xl border-slate-300">

                    <option value="">All Statuses</option>

                    @foreach(
                        \App\Enums\SavingsChallengeStatus::cases()
                        as $status
                    )

                        <option value="{{ $status->value }}"
                            @selected(
                                request('status') === $status->value
                            )>

                            {{ ucwords(str_replace(
                                '_',
                                ' ',
                                $status->value
                            )) }}

                        </option>

                    @endforeach

                </select>

            </div>

            <div>

                <label class="mb-1 block text-xs font-semibold">
                    Monitoring Category
                </label>

                <select name="monitor"
                        class="w-full rounded-xl border-slate-300">

                    @foreach(\App\Services\Admin\SavingsMonitoringService::MONITORS as $value => $label)

                        @if(in_array($value, ['maturity_review', 'matured_no_payout'], true) && !auth()->user()->can('savings-maturity.view'))
                            @continue
                        @endif
                        @if($value === 'matured_no_payout' && !auth()->user()->can('savings-payouts.view'))
                            @continue
                        @endif
                        <option value="{{ $value }}"
                            @selected(
                                request('monitor', 'all') === $value
                            )>

                            {{ $label }}

                        </option>

                    @endforeach

                </select>

            </div>

            <div>

                <label class="mb-1 block text-xs font-semibold">
                    Sort By
                </label>

                <select name="sort"
                        class="w-full rounded-xl border-slate-300">

                    @foreach([
                        'newest' => 'Newest First',
                        'oldest' => 'Oldest First',
                        'ending' => 'Earliest End Date',
                        'target' => 'Highest Target',
                    ] as $value => $label)

                        <option value="{{ $value }}"
                            @selected(
                                request('sort', 'newest') === $value
                            )>

                            {{ $label }}

                        </option>

                    @endforeach

                </select>

            </div>

        </div>

        <div class="mt-5 flex gap-3">

            <button class="rounded-xl bg-emerald-700
                           px-5 py-3 text-sm font-semibold text-white">

                Apply Filters

            </button>

            <a href="{{ route('admin.savings-challenges.index') }}"
               class="rounded-xl border px-5 py-3 text-sm">

                Reset

            </a>

        </div>

        @if($errors->any())

            <div class="mt-4 text-sm text-red-700">

                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach

            </div>

        @endif

    </form>

    <section class="overflow-hidden rounded-2xl border bg-white">

        @if(in_array($filters['monitor'] ?? '', ['fully_funded', 'maturity_review', 'matured_no_payout'], true))
            <p class="border-b bg-amber-50 p-4 text-sm text-amber-900">
                Monitoring results are not authorization to complete a challenge or make a payout.
                Open the individual challenge and follow its existing checks.
            </p>
        @endif
        <div class="border-b p-5 text-sm text-slate-500">

            {{ number_format($challenges->total()) }}
            matching savings challenges

        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full text-left text-sm">

                <thead class="bg-slate-50 text-xs text-slate-500">

                    <tr>
                        <th class="p-4">Challenge</th>
                        <th class="p-4">Customer</th>
                        <th class="p-4">Funding Progress</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Scheduled End</th>
                        @can('savings-maturity.view')
                            <th class="p-4">Recorded Maturity</th>
                        @endcan
                        <th class="p-4">Action</th>
                    </tr>

                </thead>

                <tbody class="divide-y">

                    @forelse($challenges as $challenge)

                        <tr>

                            <td class="p-4">

                                <p class="font-semibold">
                                    {{ $challenge->name }}
                                </p>

                                <p class="text-xs text-slate-500">
                                    {{ $challenge->challenge_code }}
                                </p>

                                <p class="text-xs text-slate-500">
                                    {{ $challenge->product?->name
                                        ?? 'Archived Product' }}
                                </p>

                            </td>

                            <td class="p-4">

                                <p>{{ $challenge->user?->name ?? 'Customer unavailable' }}</p>

                                @can('customers.view')

                                    <a href="{{ route(
                                        'admin.customers.show',
                                        $challenge->user_id
                                    ) }}"
                                       class="text-xs text-emerald-700">

                                        Customer Profile

                                    </a>

                                @endcan

                            </td>

                            <td class="min-w-48 p-4">

                                <p class="font-semibold">

                                    GHS {{ number_format(
                                        $challenge->total_contributed,
                                        2
                                    ) }}

                                </p>

                                <p class="text-xs text-slate-500">

                                    of GHS {{ number_format(
                                        $challenge->target_amount,
                                        2
                                    ) }}

                                </p>

                                <div class="mt-2 h-2
                                            overflow-hidden rounded-full
                                            bg-slate-100">

                                    <div class="h-full bg-emerald-600"
                                         style="width: {{ min(
                                             100,
                                             max(
                                                 0,
                                                 (float)
                                                 $challenge->funding_progress
                                             )
                                         ) }}%">

                                    </div>

                                </div>

                                <p class="mt-1 text-xs text-slate-500">

                                    {{ $challenge->funding_progress }}%

                                </p>

                            </td>

                            <td class="p-4">

                                <span class="rounded-full bg-slate-100
                                             px-3 py-1 text-xs capitalize">

                                    {{ str_replace(
                                        '_',
                                        ' ',
                                        $challenge->status->value
                                    ) }}

                                </span>

                                @if(
                                    $challenge->status->value === 'active'
                                    && $challenge->overdue_installments_count > 0
                                )

                                    <p class="mt-2 text-xs text-amber-700">

                                        {{ $challenge
                                            ->overdue_installments_count }}

                                        overdue installments

                                    </p>

                                @endif

                            </td>

                            <td class="whitespace-nowrap p-4">

                                {{ $challenge->end_date
                                    ?->format('d M Y') ?? '—' }}

                            </td>

                            @can('savings-maturity.view')
                                <td class="whitespace-nowrap p-4">
                                    @if($challenge->maturity)
                                        <p>{{ $challenge->maturity->maturity_date?->format('d M Y') ?? '—' }}</p>
                                        <p class="text-xs text-slate-500">
                                            {{ $challenge->maturity->isConfirmed() ? 'Confirmation recorded' : 'Awaiting valid confirmation' }}
                                        </p>
                                    @else
                                        <p class="text-xs text-slate-500">Not recorded</p>
                                    @endif
                                    <a href="{{ route('admin.savings-maturity.show', $challenge) }}"
                                       class="text-xs font-semibold text-emerald-700">Review maturity</a>
                                </td>
                            @endcan
                            <td class="p-4">

                                <a href="{{ route(
                                    'admin.savings-challenges.show',
                                    $challenge
                                ) }}"
                                   class="font-semibold text-emerald-700">

                                    Review

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="{{ auth()->user()->can('savings-maturity.view') ? 7 : 6 }}"
                                class="p-10 text-center text-slate-500">

                                No matching savings challenges.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t p-5">

            {{ $challenges->links() }}

        </div>

    </section>

</div>

@endsection
