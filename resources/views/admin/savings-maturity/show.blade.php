
@extends('layouts.admin')

@section('title', 'Savings Maturity')
@section('page_heading', 'Savings Maturity Review')

@section('content')

<div class="space-y-6">

    <a href="{{ route(
        'admin.savings-challenges.show',
        $challenge
    ) }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; Back to Savings Challenge

    </a>

    @if(session('success'))

        <div class="rounded-xl bg-emerald-50
                    p-4 text-sm text-emerald-800">

            {{ session('success') }}

        </div>

    @endif

    @if($errors->any())

        <div class="rounded-xl bg-red-50
                    p-4 text-sm text-red-800">

            @foreach($errors->all() as $error)

                <p>{{ $error }}</p>

            @endforeach

        </div>

    @endif

    {{-- Challenge information --}}

    <section class="rounded-2xl border bg-white p-6">

        <p class="text-xs text-slate-500">

            {{ $challenge->challenge_code }}

        </p>

        <h2 class="mt-1 text-xl font-bold">

            {{ $challenge->name }}

        </h2>

        <p class="mt-2 text-sm">

            Customer: {{ $challenge->user->name }}

        </p>

        <p class="mt-1 text-sm">

            Status:

            {{ ucwords(str_replace(
                '_',
                ' ',
                $challenge->status->value
            )) }}

        </p>

        <div class="mt-5 grid gap-4 sm:grid-cols-3">

            @foreach([
                'Savings Target' =>
                    $assessment['target_amount'],

                'Recorded Funding' =>
                    $assessment['recorded_funding'],

                'Customer Ledger Balance' =>
                    $assessment['ledger_balance'],
            ] as $label => $amount)

                <div class="rounded-xl bg-slate-50 p-4">

                    <p class="text-xs text-slate-500">
                        {{ $label }}
                    </p>

                    <p class="mt-2 text-lg font-bold">

                        GHS {{ number_format($amount, 2) }}

                    </p>

                </div>

            @endforeach

        </div>

        <p class="mt-4 text-sm text-slate-500">

            Final scheduled contribution:

            {{ $challenge->end_date
                ?->format('d M Y') ?? 'Unavailable' }}

        </p>

    </section>

    {{-- Accepted agreement --}}

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">
            Accepted Savings Agreement
        </h3>

        @if($challenge->acceptance?->agreement)

            <p class="mt-3 font-semibold">

                {{ $challenge->acceptance->agreement->title }}

            </p>

            <p class="mt-1 text-xs text-slate-500">

                Version:

                {{ $challenge->acceptance->agreement->version }}

            </p>

            <div class="mt-4 max-h-96 overflow-y-auto
                        whitespace-pre-wrap rounded-xl
                        bg-slate-50 p-5 text-sm">

                {{ $challenge->acceptance->agreement->content }}

            </div>

        @else

            <p class="mt-3 text-sm text-red-700">

                No accepted agreement is available.
                Maturity cannot be confirmed.

            </p>

        @endif

    </section>

    {{-- Maturity record --}}

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">
            Contractual Maturity Record
        </h3>

        @if($challenge->maturity)

            <dl class="mt-5 grid gap-4 sm:grid-cols-2">

                <div>

                    <dt class="text-xs text-slate-500">
                        Maturity Date
                    </dt>

                    <dd class="font-bold">

                        {{ $challenge->maturity
                            ->maturity_date->format('d M Y') }}

                    </dd>

                </div>

                <div>

                    <dt class="text-xs text-slate-500">
                        Recorded By
                    </dt>

                    <dd>

                        {{ $challenge->maturity
                            ->recorder->name }}

                    </dd>

                </div>

                <div>

                    <dt class="text-xs text-slate-500">
                        Confirmation
                    </dt>

                    <dd>

                        {{ $challenge->maturity->isConfirmed()
                            ? 'Confirmed'
                            : 'Awaiting confirmation' }}

                    </dd>

                </div>

                <div>

                    <dt class="text-xs text-slate-500">
                        Confirmed By
                    </dt>

                    <dd>

                        {{ $challenge->maturity
                            ->confirmer?->name ?? '—' }}

                    </dd>

                </div>

            </dl>

            <div class="mt-4 rounded-xl bg-slate-50 p-4">

                <p class="text-xs font-semibold">
                    Contract Reference
                </p>

                <p class="mt-2 whitespace-pre-wrap text-sm">

                    {{ $challenge->maturity
                        ->contract_reference }}

                </p>

            </div>

        @endif

        @can('savings-maturity.record')

            @if(
                !$challenge->maturity
                || (
                    !$challenge->maturity->confirmed_at
                    && (int) $challenge->maturity->recorded_by
                        === (int) auth()->id()
                )
            )

                <form method="POST"
                      action="{{ route(
                          'admin.savings-maturity.store',
                          $challenge
                      ) }}"
                      class="mt-6 space-y-4">

                    @csrf

                    <div>

                        <label class="block text-sm font-semibold">
                            Contractual Maturity Date
                        </label>

                        <input type="date"
                               name="maturity_date"
                               required
                               min="{{ $challenge->end_date
                                   ?->toDateString() }}"
                               value="{{ old(
                                   'maturity_date',
                                   $challenge->maturity
                                       ?->maturity_date
                                       ?->toDateString()
                               ) }}"
                               class="mt-2 w-full rounded-xl
                                      border-slate-300">

                    </div>

                    <div>

                        <label class="block text-sm font-semibold">

                            Agreement Clause and Maturity Basis

                        </label>

                        <textarea name="contract_reference"
                                  rows="4"
                                  required
                                  minlength="20"
                                  maxlength="2000"
                                  class="mt-2 w-full rounded-xl
                                         border-slate-300">{{ old(
                                      'contract_reference',
                                      $challenge->maturity
                                          ?->contract_reference
                                  ) }}</textarea>

                    </div>

                    <button class="rounded-xl bg-emerald-700
                                   px-5 py-3 text-sm
                                   font-semibold text-white">

                        Save Maturity Record

                    </button>

                </form>

            @endif

        @endcan

        @can('savings-maturity.confirm')

            @if(
                $challenge->maturity
                && !$challenge->maturity->confirmed_at
                && (int) $challenge->maturity->recorded_by
                    !== (int) auth()->id()
            )

                <form method="POST"
                      action="{{ route(
                          'admin.savings-maturity.confirm',
                          $challenge
                      ) }}"
                      class="mt-6 space-y-4 border-t pt-5">

                    @csrf

                    <label class="flex items-start gap-3 text-sm">

                        <input type="checkbox"
                               name="confirm_contractual_maturity"
                               value="1"
                               required
                               class="mt-1 rounded">

                        <span>

                            I have independently reviewed
                            the accepted agreement and confirm
                            that the recorded maturity date
                            reflects its contractual terms.

                        </span>

                    </label>

                    <button class="rounded-xl bg-emerald-700
                                   px-5 py-3 text-sm
                                   font-semibold text-white">

                        Confirm Contractual Maturity

                    </button>

                </form>

            @endif

        @endcan

    </section>

    {{-- Eligibility assessment --}}

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">
            Payout Eligibility Assessment
        </h3>

        <div class="mt-4 divide-y">

            @foreach($assessment['checks'] as $check => $passed)

                <div class="flex items-center
                            justify-between gap-4 py-3">

                    <span class="text-sm">

                        {{ ucwords(str_replace(
                            '_',
                            ' ',
                            $check
                        )) }}

                    </span>

                    <span class="text-xs font-semibold
                        {{ $passed
                            ? 'text-emerald-700'
                            : 'text-amber-700' }}">

                        {{ $passed ? 'Passed' : 'Restricted' }}

                    </span>

                </div>

            @endforeach

        </div>

        <div class="mt-5 rounded-xl p-5
            {{ $assessment['eligible']
                ? 'bg-emerald-50 text-emerald-800'
                : 'bg-amber-50 text-amber-800' }}">

            <h4 class="font-bold">

                {{ $assessment['eligible']
                    ? 'Preliminary Eligibility Passed'
                    : 'Payout Restricted' }}

            </h4>

            <p class="mt-2 text-sm">

                Indicative gross payout amount:

            </p>

            <p class="mt-1 text-2xl font-bold">

                GHS {{ number_format(
                    $assessment['indicative_gross_amount'],
                    2
                ) }}

            </p>

            <p class="mt-3 text-xs">

                This assessment does not approve,
                reserve or disburse customer funds.

            </p>

        </div>

    </section>

</div>

@endsection
