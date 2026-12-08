@extends('layouts.customer')

@section('title', 'My Savings Dashboard')
@section('page_heading', 'Dashboard')

@section('dashboard-content')

<div class="space-y-8">

    {{-- Welcome Section --}}

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>
            <h1 class="text-2xl font-bold text-slate-900">
                Welcome back, {{ auth()->user()->name }}
            </h1>

            <p class="mt-1 text-sm text-slate-500">
                Every contribution brings you closer to your goals.
            </p>
        </div>

        <a href="{{ route('customer.savings-products.index') }}"
           class="rounded-xl bg-emerald-600 px-5 py-3
                  text-sm font-semibold text-white
                  hover:bg-emerald-700">

            + New Savings Challenge

        </a>

    </div>


    {{-- Main Savings Balance --}}

    <div class="rounded-3xl bg-gradient-to-br
                from-emerald-800 to-emerald-600
                p-6 text-white sm:p-8">

        <p class="text-sm font-medium text-emerald-100">
            Total Savings Balance
        </p>

        <h2 class="mt-3 text-3xl font-bold sm:text-4xl">
            GHS {{ number_format($summary['savings_balance'], 2) }}
        </h2>

        <p class="mt-2 text-xs text-emerald-100">
            Your current verified savings balance.
        </p>

        <div class="mt-6 grid gap-5 border-t
                    border-white/20 pt-5 sm:grid-cols-3">

            <div>
                <p class="text-xs text-emerald-100">
                    Total Contributed
                </p>

                <p class="mt-1 text-lg font-semibold">
                    GHS {{ number_format($summary['verified_savings'], 2) }}
                </p>
            </div>

            <div>
                <p class="text-xs text-emerald-100">
                    Active Challenges
                </p>

                <p class="mt-1 text-lg font-semibold">
                    {{ $summary['active_challenge_count'] }}
                </p>
            </div>

            <div>
                <p class="text-xs text-emerald-100">
                    Completed Challenges
                </p>

                <p class="mt-1 text-lg font-semibold">
                    {{ $summary['completed_challenge_count'] }}
                </p>
            </div>

        </div>

    </div>


    {{-- Quick Actions --}}

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">

        @foreach([
            [
                'title' => 'Explore Plans',
                'description' => 'Start a new challenge',
                'route' => 'customer.savings-products.index',
            ],
            [
                'title' => 'My Savings',
                'description' => 'Manage your challenges',
                'route' => 'customer.savings.index',
            ],
            [
                'title' => 'Payment History',
                'description' => 'View your transactions',
                'route' => 'customer.payments.index',
            ],
        ] as $action)

            <a href="{{ route($action['route']) }}"
               class="rounded-2xl border bg-white p-4
                      transition hover:border-emerald-400">

                <p class="font-semibold text-emerald-700">
                    {{ $action['title'] }}
                </p>

                <p class="mt-1 text-xs text-slate-500">
                    {{ $action['description'] }}
                </p>

            </a>

        @endforeach

    </div>


    {{-- Contribution Summary --}}

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

        @foreach([
            [
                'label' => 'Savings Target',
                'amount' => $summary['total_target'],
                'description' => 'Approved and completed plans',
                'color' => 'text-slate-900',
            ],
            [
                'label' => 'Remaining Target',
                'amount' => $summary['outstanding_target'],
                'description' => 'Amount left to contribute',
                'color' => 'text-slate-900',
            ],
            [
                'label' => 'Pending Verification',
                'amount' => $summary['pending_payments'],
                'description' =>
                    $summary['pending_payment_count'] . ' pending payments',
                'color' => 'text-amber-700',
            ],
            [
                'label' => 'Overdue Contributions',
                'amount' => $summary['overdue_amount'],
                'description' =>
                    $summary['overdue_count'] . ' overdue installments',
                'color' => 'text-red-600',
            ],
        ] as $card)

            <div class="rounded-2xl border bg-white p-5">

                <p class="text-sm text-slate-500">
                    {{ $card['label'] }}
                </p>

                <p class="mt-3 text-xl font-bold {{ $card['color'] }}">
                    GHS {{ number_format($card['amount'], 2) }}
                </p>

                <p class="mt-2 text-xs text-slate-500">
                    {{ $card['description'] }}
                </p>

            </div>

        @endforeach

    </div>


    {{-- Overall Progress and Next Contribution --}}

    <div class="grid gap-5 lg:grid-cols-3">

        <div class="rounded-2xl border bg-white p-6 lg:col-span-2">

            <h3 class="mb-5 text-lg font-bold">
                Overall Savings Progress
            </h3>

            @include('customer.partials.savings-progress', [
                'target' => $summary['total_target'],
                'contributed' => $summary['funded_amount'],
            ])

        </div>

        <div class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">
                Next Outstanding Installment
            </h3>

            @if($next = $summary['next_contribution'])

                <p class="mt-3 text-xs text-slate-500">
                    {{ $next['challenge_name'] }}
                </p>

                <p class="mt-2 text-2xl font-bold">
                    GHS {{ number_format($next['amount'], 2) }}
                </p>

                <p class="mt-2 text-sm text-slate-500">
                    Due {{ $next['due_date']->format('d M Y') }}
                </p>

                @if($next['is_overdue'])

                    <p class="mt-2 text-xs font-semibold text-red-600">
                        This installment is overdue.
                    </p>

                @endif

                <a href="{{ route(
                        'customer.payments.create',
                        $next['challenge_id']
                    ) }}"
                   class="mt-5 inline-flex rounded-xl
                          bg-emerald-600 px-4 py-2.5
                          text-sm font-semibold text-white">

                    Make Contribution

                </a>

            @else

                <p class="mt-4 text-sm text-slate-500">
                    You have no outstanding installments
                    on your eligible savings challenges.
                </p>

            @endif

        </div>

    </div>


    {{-- Savings Challenges --}}

    <section class="space-y-4">

        <div class="flex items-center justify-between gap-3">

            <h3 class="text-xl font-bold">
                My Savings Challenges
            </h3>

            <a href="{{ route('customer.savings.index') }}"
               class="text-sm font-semibold text-emerald-700">

                View All

            </a>

        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">

            @forelse($challenges as $challenge)

                @include('customer.partials.challenge-card', [
                    'challenge' => $challenge
                ])

            @empty

                <div class="rounded-2xl border bg-white p-8
                            text-center md:col-span-2 xl:col-span-3">

                    <h4 class="font-bold">
                        Start Your Savings Journey
                    </h4>

                    <p class="mt-2 text-sm text-slate-500">
                        Choose a savings plan that works for you.
                    </p>

                    <a href="{{ route('customer.savings-products.index') }}"
                       class="mt-5 inline-flex rounded-xl
                              bg-emerald-600 px-5 py-3
                              text-sm font-semibold text-white">

                        Explore Savings Plans

                    </a>

                </div>

            @endforelse

        </div>

    </section>


    {{-- Recent Payments --}}

    @include('customer.partials.recent-payments', [
        'payments' => $recentPayments
    ])

</div>

@endsection
