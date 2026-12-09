
@extends('layouts.customer')

@section('title', 'My Beneficiaries')
@section('page_heading', 'My Beneficiaries')

@section('dashboard-content')

@php

    $user = auth()->user();

    $canManage =
        $user->is_active
        && $user->account_status === 'approved'
        && $user->customerProfile?->kyc_status === 'verified'
        && !$user->customerProfile
            ->correctionRequests()
            ->where('status', 'pending')
            ->exists();

@endphp

<div class="mx-auto max-w-5xl space-y-6">

    <a href="{{ route('customer.account.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Account

    </a>

    @if(session('success'))

        <div class="rounded-xl bg-emerald-50 p-4
                    text-sm text-emerald-700">

            {{ session('success') }}

        </div>

    @endif

    @if($errors->any())

        <div class="rounded-xl bg-red-50 p-4
                    text-sm text-red-700">

            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach

        </div>

    @endif

    <section class="rounded-2xl border bg-white p-6">

        <div class="flex flex-wrap items-center
                    justify-between gap-4">

            <div>

                <h2 class="text-xl font-bold">
                    My Beneficiaries
                </h2>

                <p class="mt-2 text-sm text-slate-500">

                    Manage your savings beneficiary nominations.

                </p>

            </div>

            @if($canManage)

                <a href="{{ route('customer.beneficiaries.create') }}"
                   class="rounded-xl bg-emerald-600
                          px-5 py-3 text-sm font-semibold text-white">

                    {{ $current && !$current->isRevoked()
                        ? 'Update Beneficiaries'
                        : 'Nominate Beneficiaries' }}

                </a>

            @endif

        </div>

        @if(!$canManage)

            <div class="mt-5 rounded-xl bg-amber-50 p-4
                        text-sm text-amber-800">

                An approved account, verified identity
                and no pending profile corrections are
                required to change your nominations.

            </div>

        @endif

    </section>

    @if($current && !$current->isRevoked())

        <section class="space-y-5 rounded-2xl
                        border bg-white p-6">

            <div class="flex items-center justify-between">

                <div>

                    <p class="font-bold">
                        Current Nomination
                    </p>

                    <p class="mt-1 text-xs text-slate-500">

                        Version {{ $current->version }}
                        &middot;
                        {{ $current->accepted_at->format('d M Y') }}

                    </p>

                </div>

                <span class="rounded-full bg-emerald-50
                             px-3 py-1 text-xs font-semibold
                             text-emerald-700">

                    Registered

                </span>

            </div>

            @foreach($current->beneficiaries as $beneficiary)

                <div class="rounded-xl border p-4">

                    <div class="flex items-center justify-between">

                        <div>

                            <p class="font-semibold">
                                {{ $beneficiary->full_name }}
                            </p>

                            <p class="text-sm text-slate-500">

                                {{ $beneficiary->relationship_label }}

                            </p>

                        </div>

                        <p class="text-xl font-bold text-emerald-700">

                            {{ $beneficiary->allocation_percentage }}%

                        </p>

                    </div>

                    <div class="mt-3 h-2 overflow-hidden
                                rounded-full bg-slate-100">

                        <div class="h-full rounded-full bg-emerald-600"
                             style="width: {{ $beneficiary->allocation_percentage }}%">
                        </div>

                    </div>

                </div>

            @endforeach

            <div class="flex justify-between border-t pt-4">

                <p class="font-semibold">
                    Total Allocation
                </p>

                <p class="font-bold text-emerald-700">

                    {{ $current->total_allocation }}%

                </p>

            </div>

            <a href="{{ route(
                    'customer.beneficiaries.show',
                    $current
                ) }}"
               class="text-sm font-semibold text-emerald-700">

                View Nomination Details

            </a>

        </section>

    @else

        <section class="rounded-2xl border bg-white
                        p-10 text-center">

            <h3 class="font-bold">
                No Current Beneficiaries
            </h3>

            <p class="mt-2 text-sm text-slate-500">

                You do not currently have a beneficiary nomination.

            </p>

        </section>

    @endif

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="mb-5 font-bold">
            Nomination History
        </h3>

        <div class="divide-y">

            @forelse($history as $nomination)

                <a href="{{ route(
                        'customer.beneficiaries.show',
                        $nomination
                    ) }}"
                   class="flex items-center justify-between py-4">

                    <div>

                        <p class="font-semibold">

                            Version {{ $nomination->version }}

                        </p>

                        <p class="mt-1 text-xs text-slate-500">

                            {{ $nomination->accepted_at
                                ->format('d M Y, H:i') }}

                            &middot;

                            {{ $nomination->isRevoked()
                                ? 'Revocation'
                                : $nomination->beneficiaries_count
                                    . ' beneficiaries' }}

                        </p>

                    </div>

                    <span class="text-xs font-semibold text-slate-500">

                        {{ $current?->id === $nomination->id
                            ? 'Latest'
                            : 'Historical' }}

                    </span>

                </a>

            @empty

                <p class="text-sm text-slate-500">
                    No nomination history available.
                </p>

            @endforelse

        </div>

        {{ $history->links() }}

    </section>

    @if($canManage && $current && !$current->isRevoked())

        <section class="rounded-2xl border
                        border-red-200 bg-white p-6">

            <h3 class="font-bold text-red-700">
                Withdraw Nomination
            </h3>

            <p class="mt-2 text-sm leading-6 text-slate-500">

                You may withdraw your current beneficiary
                nomination. Previous nomination records
                will remain in your account history.

            </p>

            <form method="POST"
                  action="{{ route('customer.beneficiaries.revoke') }}"
                  class="mt-5 space-y-4">

                @csrf

                <input type="hidden"
                       name="expected_version"
                       value="{{ $current->version }}">

                <label class="flex items-start gap-3 text-sm">

                    <input type="checkbox"
                           name="confirm_revocation"
                           value="1"
                           required
                           class="mt-1 rounded">

                    <span>

                        I confirm that I withdraw my
                        current beneficiary nomination.
                        I understand that previous
                        nomination records will be retained.

                    </span>

                </label>

                <button type="submit"
                        class="rounded-xl border border-red-300
                               px-5 py-3 text-sm font-semibold
                               text-red-700">

                    Withdraw Nomination

                </button>

            </form>

        </section>

    @endif

</div>

@endsection
