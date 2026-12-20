
@extends('layouts.customer')

@section('title', 'Confirm Payout')

@section('dashboard-content')

<div class="mx-auto max-w-xl space-y-6">

    <section class="rounded-2xl border bg-white p-6">

        <h1 class="text-xl font-bold">
            Confirm Your Payout
        </h1>

        <p class="mt-2 text-sm text-slate-500">

            Review your payout amount and destination
            before submitting your request.

        </p>

        <div class="mt-5 rounded-xl bg-slate-50 p-4">

            <p class="text-xs text-slate-500">
                Savings Challenge
            </p>

            <p class="font-semibold">
                {{ $challenge->name }}
            </p>

            <p class="mt-4 text-xs text-slate-500">
                Payout Destination
            </p>

            <p class="font-semibold">
                {{ $account->provider_name }}
            </p>

            <p class="text-sm text-slate-500">
                {{ $account->masked_identifier }}
            </p>

        </div>

        <dl class="mt-5 space-y-4 text-sm">

            <div class="flex justify-between">

                <dt>Gross Savings Amount</dt>

                <dd class="font-semibold">

                    GHS {{ number_format(
                        $preview['gross_amount'],
                        2
                    ) }}

                </dd>

            </div>

            <div class="flex justify-between">

                <dt>Deductions</dt>

                <dd>

                    GHS {{ number_format(
                        $preview['deduction_amount'],
                        2
                    ) }}

                </dd>

            </div>

            <div class="flex justify-between border-t pt-4">

                <dt class="font-bold">Net Payout Amount</dt>

                <dd class="text-xl font-bold text-emerald-700">

                    GHS {{ number_format(
                        $preview['net_amount'],
                        2
                    ) }}

                </dd>

            </div>

        </dl>

    </section>

    <form method="POST"
          action="{{ route(
              'customer.payouts.store',
              $challenge
          ) }}"
          x-data="{ accepted: false, submitting: false }"
          x-on:submit="submitting = true"
          class="space-y-4">

        @csrf

        <input type="hidden"
               name="token"
               value="{{ $preview['token'] }}">

        <label class="flex items-start gap-3 rounded-xl
                      border bg-white p-4 text-sm">

            <input type="checkbox"
                   name="authorize_payout"
                   value="1"
                   required
                   x-model="accepted"
                   class="mt-1 rounded">

            <span>

                I authorize EasySaveGH to process the
                displayed savings payout amount to the
                selected verified account, subject to
                administrative and financial approval.

            </span>

        </label>

        <button type="submit"
                :disabled="!accepted || submitting"
                class="w-full rounded-xl bg-emerald-700
                       px-5 py-3 font-semibold text-white
                       disabled:opacity-50">

            <span x-show="!submitting">
                Submit Payout Request
            </span>

            <span x-show="submitting" x-cloak>
                Submitting...
            </span>

        </button>

        <a href="{{ route(
            'customer.payouts.create',
            $challenge
        ) }}"
           class="block text-center text-sm
                  font-semibold text-slate-600">

            Change Payout Account

        </a>

        <p class="text-center text-xs text-slate-500">

            This request does not initiate an immediate
            transfer. Your request will undergo review.

        </p>

    </form>

</div>

@endsection
