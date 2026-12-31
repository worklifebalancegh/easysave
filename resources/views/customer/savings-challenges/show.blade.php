@extends('layouts.customer')

@section('title', 'Savings Challenge')
@section('page_heading', 'Savings Challenge Details')

@section('dashboard-content')
<div class="space-y-6">
    <a href="{{ route('customer.savings.index') }}" class="inline-flex text-sm font-semibold text-slate-600 hover:text-emerald-700">
        &larr; Back to My Savings
    </a>

    <section class="rounded-3xl bg-gradient-to-br from-emerald-900 to-emerald-700 p-6 text-white sm:p-8">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-xs text-emerald-100">{{ $challenge->challenge_code }}</p>
                <h1 class="mt-2 text-2xl font-bold sm:text-3xl">{{ $challenge->name }}</h1>
            </div>
            @include('customer.partials.challenge-status', ['status' => $challenge->status])
        </div>
        <p class="mt-6 text-sm text-emerald-100">Current savings balance</p>
        <p class="mt-2 break-words text-3xl font-bold sm:text-4xl">GHS {{ number_format($savingsBalance, 2) }}</p>
        <p class="mt-2 text-xs text-emerald-100">Recorded savings liability, excluding reserved payouts. Not an available-to-withdraw balance.</p>
        <dl class="mt-6 grid gap-4 border-t border-white/20 pt-5 sm:grid-cols-3">
            <div>
                <dt class="text-xs text-emerald-100">Savings target</dt>
                <dd class="mt-1 font-semibold">GHS {{ number_format($challenge->target_amount, 2) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-emerald-100">Start date</dt>
                <dd class="mt-1 font-semibold">{{ $challenge->start_date?->format('d M Y') ?? 'Not set' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-emerald-100">Final scheduled date</dt>
                <dd class="mt-1 font-semibold">{{ $challenge->end_date?->format('d M Y') ?? 'Not set' }}</dd>
            </div>
        </dl>
    </section>

    @include('customer.partials.enrollment-status', ['challenge' => $challenge])

    @if($scheduleSummary['requires_review'])
        <div role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            The recorded schedule, target or verified contribution totals require review. Contact support before contributing again.
        </div>
    @endif

    <div class="flex flex-wrap gap-3">
        @if($state['can_contribute'])
            <a href="{{ route('customer.payments.create', $challenge) }}" class="rounded-xl bg-emerald-600 px-5 py-3 text-sm font-semibold text-white hover:bg-emerald-700">
                {{ $challenge->status->value === 'pending_payment' ? 'Make first contribution' : 'Make contribution' }}
            </a>
        @endif
        <a href="{{ route('customer.statements.show', $challenge) }}" class="rounded-xl border border-emerald-600 bg-white px-4 py-3 text-sm font-semibold text-emerald-700">
            Contribution statement
        </a>
        @if($challenge->acceptance)
            <a href="{{ route('customer.documents.agreements.show', $challenge->acceptance) }}" class="rounded-xl border bg-white px-4 py-3 text-sm font-semibold text-slate-700">
                Savings agreement
            </a>
        @endif
        <a href="{{ route('customer.support.create', ['category' => 'savings', 'savings_challenge_id' => $challenge->id]) }}" class="rounded-xl border bg-white px-4 py-3 text-sm font-semibold text-slate-700">Get help</a>
    </div>
    @if($challenge->status->canSubmitPayment() && !$state['account_ready'])
        <p class="text-sm text-amber-800">Complete the required account approval and identity verification steps before contributing. <a href="{{ route('customer.account.index') }}" class="font-semibold underline">Review account</a>.</p>
    @endif

    <nav aria-label="Challenge sections" class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        <a class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:text-emerald-700" href="#schedule">Schedule</a>
        <a class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:text-emerald-700" href="#payments">Payments &amp; receipts</a>
        <a class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:text-emerald-700" href="#payouts">Maturity &amp; payouts</a>
    </nav>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="rounded-2xl border bg-white p-5 sm:p-6">
            <h2 class="mb-4 text-lg font-bold">Funding progress</h2>
            @include('customer.partials.savings-progress', [
                'target' => $challenge->target_amount,
                'contributed' => $verifiedAmount,
                'contributionLabel' => 'Verified contributions',
            ])
            <p class="mt-4 text-xs text-slate-500">Lifetime verified contributions to this challenge; not the current balance.</p>
            <dl class="mt-4 border-t pt-4">
                <dt class="text-sm text-slate-500">Pending payment verification</dt>
                <dd class="mt-1 text-lg font-bold text-amber-700">GHS {{ number_format($pendingAmount, 2) }}</dd>
                <p class="mt-1 text-xs text-slate-500">{{ $pendingCount }} payment(s) not yet credited.</p>
            </dl>
        </section>
        <section class="rounded-2xl border bg-white p-5 sm:p-6">
            <h2 class="text-lg font-bold">Next outstanding instalment</h2>
            @php
                $next = $scheduleSummary['next'];
            @endphp
            @if($next)
                <p class="mt-3 text-sm text-slate-500">Period {{ $next->period_number }} · {{ $next->due_date->format('d M Y') }}</p>
                <p class="mt-2 text-2xl font-bold">GHS {{ number_format($next->outstanding_amount, 2) }}</p>
                @if($next->due_date->toDateString() < $today)
                    <p class="mt-1 text-sm font-semibold text-amber-700">Past due</p>
                @elseif($next->due_date->toDateString() === $today)
                    <p class="mt-1 text-sm font-semibold text-amber-700">Due today</p>
                @endif

                @if($pendingCount > 0)
                    <p class="mt-4 text-sm text-amber-800">Awaiting verification of your submitted payment.</p>
                    <a href="{{ route('customer.savings.show', ['challenge' => $challenge, 'schedule_status' => $scheduleFilter, 'payment_status' => 'pending']) }}#payments" class="mt-3 inline-block text-sm font-semibold text-emerald-700">Track pending payments</a>
                @elseif($state['can_contribute'])
                    <a href="{{ route('customer.payments.create', $challenge) }}" class="mt-4 inline-block text-sm font-semibold text-emerald-700">Open contribution form</a>
                @else
                    <p class="mt-4 text-sm text-slate-500">Contribution actions are currently unavailable for this challenge.</p>
                @endif
            @else
                <p class="mt-4 text-sm text-slate-500">No outstanding instalments on a challenge currently accepting payments.</p>
            @endif
            <p class="mt-4 text-xs text-slate-500">The contribution form calculates the amount permitted by the existing payment rules.</p>
        </section>
    </div>

    @include('customer.partials.contribution-schedule')

    @include('customer.savings-challenges.partials.payments')

    @include('customer.savings-challenges.partials.maturity')

    @include('customer.savings-challenges.partials.payout-history')
</div>
@endsection
