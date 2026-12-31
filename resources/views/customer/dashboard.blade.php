@extends('layouts.customer')

@section('title', 'My Savings Dashboard')
@section('page_heading', 'Dashboard')

@section('dashboard-content')
<div class="space-y-7">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Welcome back, {{ auth()->user()->name }}</h1>
            <p class="mt-1 text-sm text-slate-500">Track your savings goals and payments.</p>
        </div>
        <a href="{{ route('customer.savings-products.index') }}"
           class="rounded-xl bg-emerald-600 px-5 py-3 text-sm font-semibold text-white hover:bg-emerald-700">
            Explore savings plans
        </a>
    </div>

    @unless($canContribute)
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            Contribution actions require an approved, active account with verified identity and email.
            <a href="{{ route('customer.account.index') }}" class="ml-1 font-semibold underline">Review your account</a>.
        </div>
    @endunless

    <section class="rounded-3xl bg-gradient-to-br from-emerald-900 to-emerald-700 p-6 text-white sm:p-8">
        <p class="text-sm font-medium text-emerald-100">Current savings balance</p>
        <p class="mt-2 break-words text-3xl font-bold sm:text-4xl">GHS {{ number_format($summary['savings_balance'], 2) }}</p>
        <p class="mt-2 text-sm text-emerald-100">Your recorded savings liability, excluding amounts already reserved for payout. Not an available-to-withdraw balance.</p>
        <dl class="mt-6 grid gap-5 border-t border-white/20 pt-5 sm:grid-cols-3">
            <div>
                <dt class="text-xs text-emerald-100">Reserved for payout</dt>
                <dd class="mt-1 break-words text-lg font-semibold">
                    @if($summary['reserved_payouts'] === null)
                        Requires review
                    @else
                        GHS {{ number_format($summary['reserved_payouts'], 2) }}
                    @endif
                </dd>
                <p class="mt-1 text-xs text-emerald-100">Reserved, not yet settled or restored.</p>
            </div>
            <div>
                <dt class="text-xs text-emerald-100">Lifetime verified contributions</dt>
                <dd class="mt-1 break-words text-lg font-semibold">GHS {{ number_format($summary['verified_savings'], 2) }}</dd>
                <p class="mt-1 text-xs text-emerald-100">Includes contributions to completed challenges.</p>
            </div>
            <div>
                <dt class="text-xs text-emerald-100">Settled payouts (test)</dt>
                <dd class="mt-1 break-words text-lg font-semibold">GHS {{ number_format($summary['settled_payouts'], 2) }}</dd>
                <p class="mt-1 text-xs text-emerald-100">Ledger settlement history, not confirmation of a real transfer.</p>
            </div>
        </dl>
    </section>

    <nav aria-label="Savings shortcuts" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach([
            ['My savings', 'customer.savings.index'],
            ['My payments', 'customer.payments.index'],
            ['My payouts', 'customer.payouts.index'],
            ['Payout accounts', 'customer.payout-accounts.index'],
        ] as [$label, $routeName])
            <a href="{{ route($routeName) }}" class="rounded-xl border bg-white p-4 text-center text-sm font-semibold text-slate-700 hover:border-emerald-400 hover:text-emerald-700">{{ $label }}</a>
        @endforeach
    </nav>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="text-sm text-slate-500">Active challenges</h2>
            <p class="mt-2 text-2xl font-bold">{{ $summary['active_challenge_count'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $summary['completed_challenge_count'] }} completed</p>
        </section>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="text-sm text-slate-500">Pending verification</h2>
            <p class="mt-2 break-words text-xl font-bold text-amber-700">GHS {{ number_format($summary['pending_payments'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $summary['pending_payment_count'] }} payment(s), not yet credited</p>
        </section>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="text-sm text-slate-500">Remaining goal amount</h2>
            <p class="mt-2 break-words text-xl font-bold">GHS {{ number_format($summary['outstanding_target'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-500">Across accepted and completed plans</p>
        </section>
        <section class="rounded-2xl border bg-white p-5">
            <h2 class="text-sm text-slate-500">Overdue instalments</h2>
            <p class="mt-2 break-words text-xl font-bold {{ $summary['overdue_count'] ? 'text-amber-700' : 'text-slate-900' }}">GHS {{ number_format($summary['overdue_amount'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $summary['overdue_count'] }} outstanding before today</p>
        </section>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded-2xl border bg-white p-6">
            <h2 class="font-bold text-slate-900">Overall goal progress</h2>
            <p class="mt-1 text-xs text-slate-500">Verified allocations toward accepted and completed plans. Each goal is capped at its own target.</p>
            <div class="mt-5">
                @include('customer.partials.savings-progress', ['target' => $summary['total_target'], 'contributed' => $summary['funded_amount'], 'contributionLabel' => 'Funded towards goals'])
            </div>
        </section>
        <section class="rounded-2xl border bg-white p-6">
            <h2 class="font-bold text-slate-900">Next outstanding instalment</h2>
            @php
                $next = $summary['next_contribution'];
            @endphp
            @if($next)
                <p class="mt-3 font-semibold">{{ $next['challenge_name'] ?? 'Savings challenge' }}</p>
                <p class="mt-1 text-xl font-bold">GHS {{ number_format($next['amount'], 2) }}</p>
                <p class="mt-1 text-sm {{ $next['is_overdue'] ? 'text-amber-700' : 'text-slate-500' }}">
                    {{ $next['is_overdue'] ? 'Overdue since' : 'Due' }} {{ $next['due_date']->format('d M Y') }}
                </p>
                @if($next['requires_review'])
                    <p class="mt-4 rounded-lg bg-amber-50 p-3 text-xs text-amber-800">Recorded and verified contributions differ. Contact support before contributing again.</p>
                    <a href="{{ route('customer.savings.show', $next['challenge_id']) }}" class="mt-4 inline-block text-sm font-semibold text-emerald-700">View challenge</a>
                @elseif($next['pending_verification'])
                    <p class="mt-4 rounded-lg bg-amber-50 p-3 text-xs text-amber-800">A payment for this challenge is awaiting verification. Review it before making another contribution.</p>
                    <a href="{{ route('customer.payments.index', ['status' => 'pending']) }}" class="mt-4 inline-block text-sm font-semibold text-emerald-700">Review pending payments</a>
                @elseif($canContribute)
                    <a href="{{ route('customer.payments.create', $next['challenge_id']) }}" class="mt-4 inline-block rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">Make a contribution</a>
                @else
                    <a href="{{ route('customer.savings.show', $next['challenge_id']) }}" class="mt-4 inline-block text-sm font-semibold text-emerald-700">View challenge</a>
                @endif
            @else
                <p class="mt-4 text-sm text-slate-500">No outstanding instalments found on plans currently accepting contributions.</p>
                <a href="{{ route('customer.savings.index') }}" class="mt-4 inline-block text-sm font-semibold text-emerald-700">View my savings</a>
            @endif
        </section>
    </div>

    <section>
        <div class="mb-4 flex items-center justify-between gap-3">
            <h2 class="text-lg font-bold">My savings challenges</h2>
            <a href="{{ route('customer.savings.index') }}" class="text-sm font-semibold text-emerald-700">View all</a>
        </div>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse($challenges as $challenge)
                @include('customer.partials.challenge-card', ['challenge' => $challenge])
            @empty
                <div class="rounded-2xl border bg-white p-8 text-center md:col-span-2 xl:col-span-3">
                    <h3 class="font-bold">Start your first savings challenge</h3>
                    <p class="mt-2 text-sm text-slate-500">Choose a savings plan that suits your goals.</p>
                    <a href="{{ route('customer.savings-products.index') }}" class="mt-4 inline-block rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">Browse plans</a>
                </div>
            @endforelse
        </div>
    </section>

    <div class="grid items-start gap-5 xl:grid-cols-2">
        @include('customer.partials.recent-payments', ['payments' => $recentPayments])
        <section class="overflow-hidden rounded-2xl border bg-white">
            <div class="flex items-center justify-between gap-3 p-5">
                <h2 class="text-lg font-bold">Recent payouts</h2>
                <a href="{{ route('customer.payouts.index') }}" class="text-sm font-semibold text-emerald-700">View all</a>
            </div>
            <div class="divide-y">
                @forelse($recentPayouts as $payout)
                    <a href="{{ route('customer.payouts.show', $payout) }}" class="flex flex-wrap items-start justify-between gap-4 p-5 hover:bg-slate-50">
                        <div>
                            <p class="text-sm font-semibold">{{ $payout->challenge?->name ?? 'Savings payout' }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $payout->reference }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $payout->requested_at?->timezone('Africa/Accra')->format('d M Y') }}</p>
                        </div>
                        <div class="text-right">
                            <p class="font-bold">GHS {{ number_format($payout->net_amount, 2) }}</p>
                            <p class="mt-1 text-xs font-semibold text-slate-600">
                                @if($payout->activeDisbursement?->status?->value === 'uncertain')
                                    On hold — transfer outcome being verified
                                @elseif($payout->status->value === 'settled')
                                    Settled — test
                                @else
                                    {{ $payout->status->label() }}
                                @endif
                            </p>
                        </div>
                    </a>
                @empty
                    <p class="p-10 text-center text-sm text-slate-500">No payout requests yet.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
