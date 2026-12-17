
@extends('layouts.customer')

@section('title', 'Savings Challenge')
@section('page_heading', 'Savings Challenge Details')

@section('dashboard-content')

<div class="space-y-6">

    <a href="{{ route('customer.savings.index') }}"
       class="inline-flex text-sm font-semibold text-slate-600">

        &larr; Back to My Savings

    </a>


    {{-- Challenge Overview --}}

    <div class="rounded-3xl bg-gradient-to-br
                from-emerald-800 to-emerald-600
                p-6 text-white sm:p-8">

        <div class="flex flex-wrap items-start justify-between gap-3">

            <p class="text-sm text-emerald-100">
                {{ $challenge->challenge_code }}
            </p>

            @include('customer.partials.challenge-status', [
                'status' => $challenge->status
            ])

        </div>

        <h2 class="mt-3 text-2xl font-bold">
            {{ $challenge->name }}
        </h2>

        <p class="mt-6 text-sm text-emerald-100">
            Current Savings Balance
        </p>

        <p class="mt-2 text-3xl font-bold sm:text-4xl">
            GHS {{ number_format($savingsBalance, 2) }}
        </p>

        <div class="mt-6 grid gap-5 border-t
                    border-white/20 pt-5 sm:grid-cols-3">

            <div>
                <p class="text-xs text-emerald-100">
                    Savings Target
                </p>

                <p class="mt-1 font-bold">
                    GHS {{ number_format($challenge->target_amount, 2) }}
                </p>
            </div>

            <div>
                <p class="text-xs text-emerald-100">
                    Start Date
                </p>

                <p class="mt-1 font-semibold">
                    {{ $challenge->start_date?->format('d M Y') ?? 'Not set' }}
                </p>
            </div>

            <div>
                <p class="text-xs text-emerald-100">
                    Final Due Date
                </p>

                <p class="mt-1 font-semibold">
                    {{ $challenge->end_date?->format('d M Y') ?? 'Not set' }}
                </p>
            </div>

        </div>

    </div>


    @include('customer.partials.enrollment-status', [
    'challenge' => $challenge,
    'pendingPayments' => $pendingPayments,
])


    {{-- Customer Actions --}}

    <div class="flex flex-wrap gap-3">

        @if(
            $challenge->status->canSubmitPayment()
            && bccomp($remainingAmount, '0', 2) > 0
        )

            <a href="{{ route('customer.payments.create', $challenge) }}"
               class="rounded-xl bg-emerald-600 px-5 py-3
                      text-sm font-semibold text-white">

                {{ $challenge->status->value === 'pending_payment'
                    ? 'Make First Contribution'
                    : 'Make Contribution' }}

            </a>

        @endif

        <a href="{{ route('customer.statements.show', $challenge) }}"
           class="rounded-xl border border-emerald-600
                  px-5 py-3 text-sm font-semibold text-emerald-700">

            View Savings Statement

        </a>


      @if($challenge->acceptance)

          <a href="{{ route(
                  'customer.documents.agreements.show',
                  $challenge->acceptance
              ) }}"
             class="inline-flex items-center rounded-xl
                    border bg-white px-4 py-3
                    text-sm font-semibold text-slate-700">

              View Savings Agreement

          </a>

      @endif


      <a href="{{ route('customer.support.create', [
          'category' => 'savings',
          'savings_challenge_id' => $challenge->id,
      ]) }}"
         class="rounded-xl border px-4 py-2
                text-sm font-semibold text-emerald-700">

          Get Help With This Challenge

      </a>


    </div>


    {{-- Status Information --}}

    @if($challenge->status->value === 'pending')

        <div class="rounded-xl border border-amber-200
                    bg-amber-50 p-4 text-sm text-amber-800">

            Your savings challenge is awaiting approval.
            You can make your first contribution once it is approved.

        </div>

    @elseif($challenge->status->value === 'pending_payment')

        <div class="rounded-xl border border-blue-200
                    bg-blue-50 p-4 text-sm text-blue-800">

            Your challenge has been approved. Make your first
            contribution to activate it.

        </div>

    @elseif($challenge->status->value === 'suspended')

        <div class="rounded-xl border border-red-200
                    bg-red-50 p-4 text-sm text-red-800">

            This savings challenge is currently suspended.
            Please contact customer support for assistance.

        </div>

    @elseif(
        $challenge->status->value === 'active'
        && bccomp($remainingAmount, '0', 2) === 0
    )

        <div class="rounded-xl border border-emerald-200
                    bg-emerald-50 p-4 text-sm text-emerald-800">

            Congratulations! You have reached your savings target.
            Your challenge is awaiting completion.

        </div>

    @elseif($challenge->status->value === 'completed')

        <div class="rounded-xl border border-emerald-200
                    bg-emerald-50 p-4 text-sm text-emerald-800">

            Congratulations! You have completed this savings challenge.

        </div>

    @endif


    {{-- Funding Progress --}}

    <div class="rounded-2xl border bg-white p-6">

        <h3 class="mb-5 text-lg font-bold">
            Savings Progress
        </h3>

        @include('customer.partials.savings-progress', [
            'target' => $challenge->target_amount,
            'contributed' => $verifiedAmount,
        ])

    </div>


    {{-- Contribution Summary --}}

    <div class="grid gap-4 sm:grid-cols-3">

        <div class="rounded-2xl border bg-white p-5">

            <p class="text-sm text-slate-500">
                Verified Contributions
            </p>

            <p class="mt-2 text-xl font-bold text-emerald-700">
                GHS {{ number_format($verifiedAmount, 2) }}
            </p>

        </div>

        <div class="rounded-2xl border bg-white p-5">

            <p class="text-sm text-slate-500">
                Remaining Target
            </p>

            <p class="mt-2 text-xl font-bold">
                GHS {{ number_format($remainingAmount, 2) }}
            </p>

        </div>

        <div class="rounded-2xl border bg-white p-5">

            <p class="text-sm text-slate-500">
                Pending Verification
            </p>

            <p class="mt-2 text-xl font-bold text-amber-700">
                GHS {{ number_format($pendingAmount, 2) }}
            </p>

            <p class="mt-1 text-xs text-slate-500">
                {{ $pendingPayments->count() }} pending payments
            </p>

        </div>

    </div>


    {{-- Contribution Schedule --}}

    @include('customer.partials.contribution-schedule', [
        'challenge' => $challenge,
        'schedules' => $schedules,
    ])


    {{-- Recent Payments --}}

    @include('customer.partials.recent-payments', [
        'payments' => $recentPayments
    ])


    @if(in_array(
    $challenge->status->value,
    ['pending_payment', 'active', 'completed'],
    true
))

    @include(
        'customer.savings-challenges.partials.maturity'
    )

@endif

</div>

@endsection
