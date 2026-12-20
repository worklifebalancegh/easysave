
@extends('layouts.customer')

@section('title', 'Request Payout')

@section('dashboard-content')

<div class="mx-auto max-w-2xl space-y-6">

    <a href="{{ route('customer.payouts.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Payouts

    </a>

    <section class="rounded-2xl bg-emerald-900 p-6 text-white">

        <p class="text-sm text-emerald-100">
            {{ $challenge->name }}
        </p>

        <h1 class="mt-2 text-2xl font-bold">
            Request Savings Payout
        </h1>

        <p class="mt-5 text-xs text-emerald-100">
            Indicative Eligible Balance
        </p>

        <p class="mt-1 text-3xl font-bold">

            GHS {{ number_format(
                $assessment['indicative_gross_amount'],
                2
            ) }}

        </p>

    </section>

    @if($errors->any())

        <div class="rounded-xl bg-red-50 p-4 text-red-800">

            @foreach($errors->all() as $error)

                <p class="text-sm">{{ $error }}</p>

            @endforeach

        </div>

    @endif

    @if(!$assessment['eligible'])

        <section class="rounded-2xl border bg-white p-6">

            <h2 class="font-bold">
                Payout Currently Restricted
            </h2>

            <p class="mt-2 text-sm text-slate-500">

                Your savings have not passed all required
                payout checks. Please contact customer
                support for assistance.

            </p>

            <a href="{{ route(
                'customer.payout-accounts.index'
            ) }}"
               class="mt-4 inline-block text-sm
                      font-semibold text-emerald-700">

                Review My Payout Accounts

            </a>

        </section>

    @elseif($accounts->isEmpty())

        <section class="rounded-2xl border bg-white p-6">

            <h2 class="font-bold">
                Verified Payout Account Required
            </h2>

            <p class="mt-2 text-sm text-slate-500">

                Register and verify your own bank or mobile
                money account before requesting a payout.

            </p>

            <a href="{{ route(
                'customer.payout-accounts.index'
            ) }}"
               class="mt-4 inline-block font-semibold
                      text-emerald-700">

                Manage Payout Accounts

            </a>

        </section>

    @else

        <form method="POST"
              action="{{ route(
                  'customer.payouts.preview',
                  $challenge
              ) }}"
              class="space-y-5">

            @csrf

            <section class="rounded-2xl border bg-white p-6">

                <h2 class="font-bold">
                    Select Payout Account
                </h2>

                <div class="mt-5 space-y-3">

                    @foreach($accounts as $account)

                        <label class="flex cursor-pointer
                                      items-center gap-4
                                      rounded-xl border p-4">

                            <input type="radio"
                                   name="payout_account_id"
                                   value="{{ $account->id }}"
                                   required
                                   @checked(
                                       (string) old(
                                           'payout_account_id'
                                       ) === (string) $account->id
                                   )>

                            <div class="flex-1">

                                <p class="font-semibold">

                                    {{ $account->provider_name }}

                                </p>

                                <p class="text-sm text-slate-500">

                                    {{ $account->masked_identifier }}

                                </p>

                                <p class="mt-1 text-xs
                                          text-emerald-700">

                                    Verified Account

                                    @if($account->is_default)
                                        · Default
                                    @endif

                                </p>

                            </div>

                        </label>

                    @endforeach

                </div>

            </section>

            <button class="w-full rounded-xl bg-emerald-700
                           px-5 py-3 font-semibold text-white">

                Continue to Payout Summary

            </button>

        </form>

    @endif

</div>

@endsection
