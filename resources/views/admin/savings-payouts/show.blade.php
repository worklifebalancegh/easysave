
@extends('layouts.payout-operations')

@section('title', 'Payout Review')

@section('dashboard-content')

@php
    use App\Enums\SavingsPayoutStatus as Status;

    $destination = $payout->payout_account_snapshot;

    $officer = auth()->user();

    $assigned = (int) $payout->assigned_to
        === (int) $officer->id;

    $independent = !$assigned
        && (int) $payout->reviewed_by
            !== (int) $officer->id;
@endphp

<div class="space-y-6">

    <a href="{{ route('admin.savings-payouts.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; Payout Queue

    </a>

    @if(session('success'))

        <div class="rounded-xl bg-emerald-50 p-4
                    text-sm text-emerald-800">

            {{ session('success') }}

        </div>

    @endif

    @if($errors->any())

        <div class="rounded-xl bg-red-50 p-4
                    text-sm text-red-800">

            @foreach($errors->all() as $error)

                <p>{{ $error }}</p>

            @endforeach

        </div>

    @endif

    <section class="rounded-2xl bg-emerald-900 p-6 text-white">

        <div class="flex flex-wrap items-start
                    justify-between gap-4">

            <div>

                <p class="break-all text-xs text-emerald-100">
                    {{ $payout->reference }}
                </p>

                <h1 class="mt-3 text-3xl font-bold">

                    GHS {{ number_format(
                        $payout->net_amount,
                        2
                    ) }}

                </h1>

                <p class="mt-2 text-sm text-emerald-100">
                    {{ $payout->challenge->name }}
                </p>

            </div>

            <span class="rounded-full bg-white/10
                         px-4 py-2 text-xs font-semibold">

                {{ $payout->status->label() }}

            </span>

        </div>

    </section>

    <div class="grid gap-6 lg:grid-cols-2">

        <section class="rounded-2xl border bg-white p-6">

            <h2 class="font-bold">
                Customer Information
            </h2>

            <dl class="mt-5 space-y-3 text-sm">

                <div class="flex justify-between">

                    <dt class="text-slate-500">Name</dt>
                    <dd>{{ $payout->user->name }}</dd>

                </div>

                <div class="flex justify-between">

                    <dt class="text-slate-500">Account</dt>
                    <dd>{{ $payout->user->account_status }}</dd>

                </div>

                <div class="flex justify-between">

                    <dt class="text-slate-500">KYC</dt>

                    <dd>

                        {{ $payout->user->customerProfile
                            ?->kyc_status ?? 'Unavailable' }}

                    </dd>

                </div>

                <div class="flex justify-between">

                    <dt class="text-slate-500">Maturity</dt>

                    <dd>

                        {{ $payout->challenge->maturity
                            ?->maturity_date?->format('d M Y')
                            ?? 'Unavailable' }}

                    </dd>

                </div>

            </dl>

        </section>

        <section class="rounded-2xl border bg-white p-6">

            <h2 class="font-bold">
                Original Payout Destination
            </h2>

            <dl class="mt-5 space-y-3 text-sm">

                <div class="flex justify-between">

                    <dt class="text-slate-500">Provider</dt>

                    <dd>{{ $destination['provider_code'] }}</dd>

                </div>

                <div class="flex justify-between">

                    <dt class="text-slate-500">Account</dt>

                    <dd>
                        {{ $destination['masked_identifier'] }}
                    </dd>

                </div>

                <div class="flex justify-between">

                    <dt class="text-slate-500">Current status</dt>

                    <dd>

                        {{ $payout->payoutAccount
                            ?->status?->value ?? 'Unavailable' }}

                    </dd>

                </div>

                <div class="flex justify-between">

                    <dt class="text-slate-500">Currency</dt>
                    <dd>{{ $payout->currency }}</dd>

                </div>

            </dl>

        </section>

    </div>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="font-bold">
            Administrative Responsibility
        </h2>

        <dl class="mt-4 space-y-3 text-sm">

            <div class="flex justify-between">

                <dt>Assigned Officer</dt>

                <dd>

                    {{ $payout->assignedOfficer
                        ?->name ?? 'Unassigned' }}

                </dd>

            </div>

            <div class="flex justify-between">

                <dt>Reviewed By</dt>

                <dd>

                    {{ $payout->reviewingOfficer
                        ?->name ?? 'Pending' }}

                </dd>

            </div>

            <div class="flex justify-between">

                <dt>Authorized By</dt>

                <dd>

                    {{ $payout->authorizingOfficer
                        ?->name ?? 'Pending' }}

                </dd>

            </div>

            <div class="flex justify-between">

                <dt>Review Round</dt>
                <dd>{{ $payout->review_round }}</dd>

            </div>

        </dl>

    </section>

    @if(config('payouts.review_enabled'))

        @include(
            'admin.savings-payouts.partials.review-actions'
        )

    @endif

    @include('admin.savings-payouts.partials.reservation-actions')
    @include('admin.savings-payouts.partials.disbursement-actions')
    @include('admin.savings-payouts.partials.settlement-actions')
    @include('admin.savings-payouts.partials.reversal-actions')

    @include(
        'admin.savings-payouts.partials.review-history'
    )

</div>

@endsection
