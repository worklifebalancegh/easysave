
@extends('layouts.customer')

@section('title', 'Explore Savings')
@section('page_heading', 'Explore Savings')

@section('dashboard-content')

<div class="space-y-7">

    {{-- Hero Section --}}

    <section class="overflow-hidden rounded-2xl
                    bg-emerald-800 p-6 text-white
                    sm:p-9">

        <p class="text-xs font-semibold uppercase
                  tracking-widest text-emerald-200">

            EasySaveGH Savings

        </p>

        <h2 class="mt-3 max-w-xl text-3xl font-bold">

            Small steps. Bigger goals.

        </h2>

        <p class="mt-3 max-w-xl text-sm
                  leading-6 text-emerald-100">

            Discover flexible savings challenges designed
            to help you build financial discipline and
            achieve your personal goals.

        </p>

        <a href="{{ route('customer.savings.index') }}"
           class="mt-5 inline-flex rounded-xl
                  bg-white px-5 py-3 text-sm
                  font-semibold text-emerald-800">

            View My Savings

        </a>

    </section>


    {{-- Category Navigation --}}

    @php

        $categories = [
            '' => 'All Products',
            'weekly' => 'Weekly Savings',
            'monthly' => 'Monthly Savings',
            'daily' => 'Daily Susu',
        ];

    @endphp

    <div class="flex flex-wrap gap-2">

        @foreach($categories as $value => $label)

            @php

                $selected =
                    request('frequency', '') === $value;

                $count = $value === ''
                    ? $productCounts->sum()
                    : ($productCounts[$value] ?? 0);

            @endphp

            <a href="{{ route(
                    'customer.savings-products.index',
                    array_filter([
                        'frequency' => $value,
                        'amount_rule' => request('amount_rule'),
                        'start_rule' => request('start_rule'),
                    ])
                ) }}"
               class="rounded-xl border px-4 py-2.5
                      text-sm font-semibold
                      {{ $selected
                          ? 'border-emerald-600 bg-emerald-600 text-white'
                          : 'border-slate-200 bg-white text-slate-600' }}">

                {{ $label }} ({{ $count }})

            </a>

        @endforeach

    </div>


    {{-- Product Filters --}}

    <form method="GET"
          action="{{ route(
              'customer.savings-products.index'
          ) }}"
          class="flex flex-wrap items-end gap-4
                 rounded-2xl border bg-white p-4">

        <input type="hidden"
               name="frequency"
               value="{{ request('frequency') }}">

        <div class="min-w-40 flex-1">

            <label for="amount_rule"
                   class="mb-2 block text-xs font-semibold">

                Contribution Model

            </label>

            <select id="amount_rule"
                    name="amount_rule"
                    class="w-full rounded-xl
                           border-slate-300 text-sm">

                <option value="">All Models</option>

                <option value="fixed"
                    @selected(request('amount_rule') === 'fixed')>

                    Fixed Contributions

                </option>

                <option value="incremental"
                    @selected(request('amount_rule') === 'incremental')>

                    Increasing Contributions

                </option>

            </select>

        </div>

        <div class="min-w-40 flex-1">

            <label for="start_rule"
                   class="mb-2 block text-xs font-semibold">

                Starting Preference

            </label>

            <select id="start_rule"
                    name="start_rule"
                    class="w-full rounded-xl
                           border-slate-300 text-sm">

                <option value="">Any Start Date</option>

                <option value="flexible"
                    @selected(request('start_rule') === 'flexible')>

                    Flexible Start

                </option>

                <option value="calendar_year"
                    @selected(request('start_rule') === 'calendar_year')>

                    January 1

                </option>

                <option value="calendar_month"
                    @selected(request('start_rule') === 'calendar_month')>

                    First Day of Month

                </option>

            </select>

        </div>

        <button type="submit"
                class="rounded-xl bg-slate-900
                       px-5 py-2.5 text-sm
                       font-semibold text-white">

            Apply Filters

        </button>

        <a href="{{ route(
                'customer.savings-products.index'
            ) }}"
           class="rounded-xl border px-4 py-2.5
                  text-sm font-medium">

            Reset

        </a>

    </form>


    {{-- Product Listing --}}

    <div>

        <h2 class="text-xl font-bold text-slate-900">

            Available Savings Plans

        </h2>

        <p class="mt-1 text-sm text-slate-500">

            {{ $products->count() }}
            savings {{ Str::plural('plan', $products->count()) }}
            available.

        </p>

    </div>

    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">

        @forelse($products as $product)

            @include(
                'customer.partials.savings-product-card',
                ['product' => $product]
            )

        @empty

            <div class="rounded-2xl border bg-white
                        p-10 text-center
                        md:col-span-2 xl:col-span-3">

                <h3 class="font-bold">

                    No Savings Plans Available

                </h3>

                <p class="mt-2 text-sm text-slate-500">

                    Try changing your filters or check
                    back later for available savings plans.

                </p>

                <a href="{{ route(
                        'customer.savings-products.index'
                    ) }}"
                   class="mt-4 inline-block text-sm
                          font-semibold text-emerald-700">

                    View All Products

                </a>

            </div>

        @endforelse

    </div>


    {{-- Savings Education --}}

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="text-lg font-bold">

            Understanding Your Savings Options

        </h3>

        <div class="mt-5 grid gap-5 md:grid-cols-2">

            <div class="rounded-xl bg-slate-50 p-5">

                <h4 class="font-semibold">

                    Fixed Contributions

                </h4>

                <p class="mt-2 text-sm leading-6 text-slate-600">

                    Contribute the same amount every day,
                    week or month. Ideal for predictable
                    budgeting and consistent savings.

                </p>

            </div>

            <div class="rounded-xl bg-slate-50 p-5">

                <h4 class="font-semibold">

                    Increasing Contributions

                </h4>

                <p class="mt-2 text-sm leading-6 text-slate-600">

                    Start with a base amount and increase
                    your contribution by that amount
                    every period.

                </p>

            </div>

        </div>

    </section>

</div>

@endsection
