
@extends('layouts.customer')

@section('title', 'My Payout Accounts')
@section('page_heading', 'Payout Accounts')

@section('dashboard-content')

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
                    My Payout Accounts
                </h2>

                <p class="mt-2 text-sm text-slate-500">

                    Manage your verified financial destinations.

                </p>

            </div>

            @if($canManage &&
                $summary['registered'] <
                    config('payouts.maximum_accounts'))

                <a href="{{ route(
                        'customer.payout-accounts.create'
                    ) }}"
                   class="rounded-xl bg-emerald-600
                          px-5 py-3 text-sm font-semibold
                          text-white">

                    + Add Payout Account

                </a>

            @endif

        </div>

    </section>

    <div class="grid grid-cols-3 gap-3">

        @foreach([
            'Registered' => $summary['registered'],
            'Verified' => $summary['verified'],
            'Pending' => $summary['pending'],
        ] as $label => $value)

            <div class="rounded-2xl border bg-white p-4">

                <p class="text-xs text-slate-500">
                    {{ $label }}
                </p>

                <p class="mt-2 text-2xl font-bold">
                    {{ $value }}
                </p>

            </div>

        @endforeach

    </div>

    @if(!$summary['default'])

        <div class="rounded-xl bg-amber-50 p-4
                    text-sm text-amber-800">

            You have not selected a default payout account.
            Select a verified account as your preferred
            destination.

        </div>

    @endif

    @if(!$canManage)

        <div class="rounded-xl bg-blue-50 p-4
                    text-sm text-blue-800">

            Account approval and identity verification
            are required to register or select payout accounts.

        </div>

    @endif

    <div class="grid gap-5 md:grid-cols-2">

        @forelse($accounts as $account)

            @php

                $statusClass = match(
                    $account->status->value
                ) {
                    'verified' =>
                        'bg-emerald-50 text-emerald-700',

                    'pending' =>
                        'bg-amber-50 text-amber-700',

                    'rejected' =>
                        'bg-red-50 text-red-700',

                    default =>
                        'bg-slate-100 text-slate-600',
                };

            @endphp

            <article class="space-y-5 rounded-2xl border
                            bg-white p-6
                            {{ $account->is_default
                                ? 'border-emerald-500'
                                : 'border-slate-200' }}">

                <div class="flex items-start justify-between">

                    <div>

                        <h3 class="font-bold">
                            {{ $account->provider_name }}
                        </h3>

                        <p class="mt-1 text-xs text-slate-500">

                            {{ $account->account_type_label }}
                            &middot;
                            {{ $account->currency }}

                        </p>

                    </div>

                    <span class="rounded-full px-3 py-1
                                 text-xs font-semibold
                                 {{ $statusClass }}">

                        {{ $account->status->label() }}

                    </span>

                </div>

                <p class="text-2xl font-bold tracking-wider">

                    {{ $account->masked_identifier }}

                </p>

                @if($account->is_default)

                    <p class="text-sm font-semibold
                              text-emerald-700">

                        Default Payout Account

                    </p>

                @endif

                <div class="space-y-1 text-xs text-slate-500">

                    <p>

                        Registered:
                        {{ $account->created_at->format('d M Y') }}

                    </p>

                    @if($account->verified_at)

                        <p>

                            Verified:
                            {{ $account->verified_at->format('d M Y') }}

                        </p>

                    @endif

                </div>

                @if($account->status->value === 'rejected')

                    <p class="rounded-lg bg-red-50 p-3
                              text-xs text-red-700">

                        This account could not be verified.
                        Contact support for assistance or
                        register a replacement account.

                    </p>

                @endif

                @if($canManage &&
                    $account->isVerified() &&
                    !$account->is_default)

                    <form method="POST"
                          action="{{ route(
                              'customer.payout-accounts.default',
                              $account
                          ) }}"
                          class="space-y-3">

                        @csrf
                        @method('PATCH')

                        <label class="flex items-start
                                      gap-2 text-xs">

                            <input type="checkbox"
                                   name="confirm_default"
                                   value="1"
                                   required
                                   class="rounded">

                            Use this account as my preferred
                            payout destination.

                        </label>

                        <button class="w-full rounded-xl
                                       border border-emerald-300
                                       px-4 py-2 text-sm
                                       font-semibold
                                       text-emerald-700">

                            Set as Default

                        </button>

                    </form>

                @endif

                @if($account->status->canBeDeactivated())

                    <details class="border-t pt-4">

                        <summary class="cursor-pointer
                                        text-sm font-semibold
                                        text-red-600">

                            Deactivate Account

                        </summary>

                        <form method="POST"
                              action="{{ route(
                                  'customer.payout-accounts.deactivate',
                                  $account
                              ) }}"
                              class="mt-4 space-y-3">

                            @csrf
                            @method('PATCH')

                            <p class="text-xs text-slate-500">

                                This account will no longer
                                be available for future payouts.

                            </p>

                            <label class="flex items-start
                                          gap-2 text-xs">

                                <input type="checkbox"
                                       name="confirm_deactivation"
                                       value="1"
                                       required
                                       class="rounded">

                                I confirm account deactivation.

                            </label>

                            <button class="rounded-lg
                                           bg-red-600 px-4 py-2
                                           text-sm text-white">

                                Confirm Deactivation

                            </button>

                        </form>

                    </details>

                @endif

            </article>

        @empty

            <div class="rounded-2xl border bg-white p-10
                        text-center md:col-span-2">

                <h3 class="font-bold">
                    No Payout Accounts Registered
                </h3>

                <p class="mt-2 text-sm text-slate-500">

                    Register your personal Mobile Money
                    or bank account to get started.

                </p>

            </div>

        @endforelse

    </div>

    {{ $accounts->links() }}

    <div class="rounded-xl bg-slate-100 p-4
                text-xs leading-6 text-slate-600">

        Registering or selecting a payout account does not
        initiate a withdrawal or transfer from your savings.

    </div>

</div>

@endsection
