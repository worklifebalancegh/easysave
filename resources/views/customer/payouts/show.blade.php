
@extends('layouts.customer')

@section('title', 'Payout Details')

@section('dashboard-content')

@php
    $destination = $payout->payout_account_snapshot;
@endphp

<div class="mx-auto max-w-2xl space-y-6">

  <p class="mt-4 text-sm text-emerald-100">

      {{ $payout->status->customerMessage() }}

  </p>

    <a href="{{ route('customer.payouts.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Payouts

    </a>

    @if(session('success'))

        <div class="rounded-xl bg-emerald-50 p-4
                    text-sm text-emerald-800">

            {{ session('success') }}

        </div>

    @endif

    @if($errors->any())

        <div class="rounded-xl bg-red-50 p-4 text-red-800">

            @foreach($errors->all() as $error)

                <p class="text-sm">{{ $error }}</p>

            @endforeach

        </div>

    @endif

    <section class="rounded-2xl bg-emerald-900 p-6 text-white">

        <p class="break-all text-xs text-emerald-100">

            {{ $payout->reference }}

        </p>

        <p class="mt-4 text-3xl font-bold">

            GHS {{ number_format(
                $payout->net_amount,
                2
            ) }}

        </p>

        <p class="mt-2 text-sm text-emerald-100">

            {{ $payout->status->label() }}

        </p>

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="font-bold">Payout Information</h2>

        <dl class="mt-5 space-y-4 text-sm">

            <div class="flex justify-between gap-4">

                <dt class="text-slate-500">
                    Savings Challenge
                </dt>

                <dd class="text-right font-semibold">

                    {{ $payout->challenge->name }}

                </dd>

            </div>

            <div class="flex justify-between">

                <dt class="text-slate-500">
                    Payout Destination
                </dt>

                <dd class="font-semibold">

                    {{ $destination['provider_code'] }}

                    {{ $destination['masked_identifier'] }}

                </dd>

            </div>

            <div class="flex justify-between">

                <dt class="text-slate-500">Gross Amount</dt>

                <dd>

                    GHS {{ number_format(
                        $payout->gross_amount,
                        2
                    ) }}

                </dd>

            </div>

            <div class="flex justify-between">

                <dt class="text-slate-500">Deductions</dt>

                <dd>

                    GHS {{ number_format(
                        $payout->deduction_amount,
                        2
                    ) }}

                </dd>

            </div>

            <div class="flex justify-between border-t pt-4">

                <dt class="font-semibold">Net Amount</dt>

                <dd class="font-bold text-emerald-700">

                    GHS {{ number_format(
                        $payout->net_amount,
                        2
                    ) }}

                </dd>

            </div>

        </dl>

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="font-bold">Payout Activity</h2>

        <div class="mt-5 space-y-5">

            @foreach($payout->events as $event)

                <div class="flex items-start gap-3">

                    <div class="mt-1 h-3 w-3 rounded-full
                                bg-emerald-600"></div>

                    <div>

                        <p class="text-sm font-semibold">

                            {{
                                \App\Enums\SavingsPayoutStatus
                                    ::from($event->new_status)
                                    ->label()
                            }}

                        </p>

                        <p class="mt-1 text-xs text-slate-500">

                            {{ $event->occurred_at
                                ->timezone('Africa/Accra')
                                ->format('d M Y, h:i A') }}

                        </p>

                    </div>

                </div>

            @endforeach

        </div>

    </section>

    @if($payout->canCustomerCancel())

        <section class="rounded-2xl border bg-white p-6"
                 x-data="{ cancelling: false }">

            <button type="button"
                    x-show="!cancelling"
                    x-on:click="cancelling = true"
                    class="text-sm font-semibold text-red-700">

                Cancel Payout Request

            </button>

            <form method="POST"
                  x-show="cancelling"
                  x-cloak
                  action="{{ route(
                      'customer.payouts.cancel',
                      $payout
                  ) }}"
                  class="space-y-4">

                @csrf
                @method('PATCH')

                <p class="text-sm text-slate-500">

                    Cancelling this request will stop its
                    current review process. Your savings
                    contribution records will remain unchanged.

                </p>

                <label class="flex gap-3 text-sm">

                    <input type="checkbox"
                           name="confirm_cancellation"
                           value="1"
                           required>

                    I confirm that I want to cancel
                    this payout request.

                </label>

                <button class="rounded-xl bg-red-700
                               px-4 py-3 text-sm
                               font-semibold text-white">

                    Confirm Cancellation

                </button>

            </form>

        </section>

    @endif

</div>

@endsection
