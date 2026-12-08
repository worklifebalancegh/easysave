@extends('layouts.customer')

@section('title', 'Make a Contribution')
@section('page_heading', 'Make a Contribution')

@section('dashboard-content')

@php
    $available = $contribution['available_to_submit'];

    $options = [
        [
            'label' => 'Next Outstanding Installment',
            'amount' => $contribution['next_amount'],
        ],
        [
            'label' => 'Clear Overdue Installments',
            'amount' => $contribution['overdue_amount'],
        ],
        [
            'label' => 'Maximum Available Contribution',
            'amount' => $available,
        ],
    ];

    $options = array_filter(
        $options,
        fn ($option) =>
            bccomp($option['amount'], '0', 2) > 0
            && bccomp($option['amount'], $available, 2) <= 0
    );
@endphp

<div class="mx-auto max-w-3xl space-y-6">

    <a href="{{ route('customer.savings.show', $challenge) }}"
       class="text-sm font-semibold text-slate-600">

        &larr; Back to Savings Challenge

    </a>


    {{-- Challenge Overview --}}

    <div class="rounded-2xl border bg-white p-6">

        <p class="text-xs font-semibold text-emerald-700">
            {{ $challenge->challenge_code }}
        </p>

        <h2 class="mt-2 text-xl font-bold">
            {{ $challenge->name }}
        </h2>

        <div class="mt-5">

            @include('customer.partials.savings-progress', [
                'target' => $contribution['target'],
                'contributed' => $contribution['contributed'],
            ])

        </div>

        <div class="mt-5 grid grid-cols-2 gap-4 border-t pt-5">

            <div>
                <p class="text-xs text-slate-500">
                    Pending Verification
                </p>

                <p class="mt-1 font-bold text-amber-700">
                    GHS {{ number_format(
                        $contribution['pending_amount'], 2
                    ) }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">
                    Available to Contribute
                </p>

                <p class="mt-1 font-bold text-emerald-700">
                    GHS {{ number_format($available, 2) }}
                </p>
            </div>

        </div>

    </div>


    @if($errors->any())

        <div role="alert"
             class="rounded-xl border border-red-200
                    bg-red-50 p-4 text-sm text-red-700">

            <p class="font-semibold">
                Please review your payment details.
            </p>

            <ul class="mt-2 list-disc space-y-1 pl-5">

                @foreach($errors->all() as $error)

                    <li>{{ $error }}</li>

                @endforeach

            </ul>

            <p class="mt-3 font-medium">
                If you have already transferred money,
                do not send it again.
            </p>

        </div>

    @endif


    @if(bccomp($available, '0', 2) === 0)

        <div class="rounded-xl border border-amber-200
                    bg-amber-50 p-5 text-sm text-amber-800">

            <h3 class="font-bold">
                No Additional Contribution Required
            </h3>

            <p class="mt-2">
                Your verified and pending contributions
                currently cover your savings target.
                Please wait for pending payments to be reviewed.
            </p>

            <a href="{{ route('customer.payments.index') }}"
               class="mt-3 inline-block font-semibold underline">

                View Payment History

            </a>

        </div>

    @elseif($destinations->isEmpty())

        <div class="rounded-xl border border-red-200
                    bg-red-50 p-5 text-sm text-red-700">

            <h3 class="font-bold">
                Payment Accounts Unavailable
            </h3>

            <p class="mt-2">
                No verified receiving account is currently
                available. Please do not transfer money until
                an official account is displayed.
            </p>

        </div>

    @else

        <form method="POST"
              action="{{ route(
                  'customer.payments.store',
                  $challenge
              ) }}"
              x-data="{
                  amount: @js(old('amount', '')),
                  destination: @js((string) old(
                      'payment_destination_id', ''
                  )),
                  maxAmount: @js($available),
                  confirmed: false,
                  submitting: false,

                  get validAmount() {
                      return /^\d{1,13}(\.\d{1,2})?$/.test(
                          String(this.amount)
                      )
                      && Number(this.amount) > 0
                      && Number(this.amount) <= Number(this.maxAmount);
                  }
              }"
              @submit="submitting = true"
              class="space-y-6">

            @csrf


            {{-- Step 1: Contribution Amount --}}

            <section class="rounded-2xl border bg-white p-6">

                <h3 class="text-lg font-bold">
                    1. Choose Contribution Amount
                </h3>

                <p class="mt-1 text-sm text-slate-500">
                    Select a recommended amount or enter
                    your preferred contribution.
                </p>

                <div class="mt-5 space-y-3">

                    @foreach($options as $option)

                        <button type="button"
                                @click="
                                    amount = @js($option['amount']);
                                    confirmed = false
                                "
                                :class="Number(amount) ===
                                    Number(@js($option['amount']))
                                    ? 'border-emerald-500 bg-emerald-50'
                                    : 'border-slate-200'"
                                class="flex w-full items-center
                                       justify-between gap-3
                                       rounded-xl border p-4 text-left">

                            <span class="text-sm font-medium">
                                {{ $option['label'] }}
                            </span>

                            <span class="text-sm font-bold">
                                GHS {{ number_format(
                                    $option['amount'], 2
                                ) }}
                            </span>

                        </button>

                    @endforeach

                </div>

                <div class="mt-5">

                    <label for="amount"
                           class="mb-2 block text-sm font-semibold">

                        Amount to Contribute (GHS)

                    </label>

                    <input id="amount"
                           name="amount"
                           type="number"
                           min="0.01"
                           max="{{ $available }}"
                           step="0.01"
                           inputmode="decimal"
                           x-model="amount"
                           @input="confirmed = false"
                           required
                           class="w-full rounded-xl
                                  border-slate-300 p-4
                                  text-xl font-bold">

                    <p class="mt-2 text-xs text-slate-500">
                        Maximum available:
                        GHS {{ number_format($available, 2) }}
                    </p>

                </div>

            </section>


            {{-- Step 2: Receiving Account --}}

            <section class="rounded-2xl border bg-white p-6">

                <h3 class="text-lg font-bold">
                    2. Select Mobile Money Account
                </h3>

                <p class="mt-1 text-sm text-slate-500">
                    Transfer money only to an official
                    receiving account listed below.
                </p>

                <div class="mt-5 space-y-3">

                    @foreach($destinations as $account)

                        <label
                            :class="destination ===
                                @js((string) $account->id)
                                ? 'border-emerald-500 bg-emerald-50'
                                : 'border-slate-200'"
                            class="flex cursor-pointer items-start
                                   gap-3 rounded-xl border p-4">

                            <input type="radio"
                                   name="payment_destination_id"
                                   value="{{ $account->id }}"
                                   x-model="destination"
                                   @change="confirmed = false"
                                   required
                                   class="mt-1 text-emerald-600">

                            <div class="min-w-0 flex-1">

                                <p class="text-xs font-semibold
                                          uppercase text-emerald-700">

                                    {{ $account->provider }}

                                </p>

                                <p class="mt-1 font-bold">
                                    {{ $account->name }}
                                </p>

                                <p class="mt-2 text-xl font-bold">
                                    {{ $account->phone_number }}
                                </p>

                                <p class="mt-1 text-sm text-slate-600">

                                    Account Name:
                                    {{ $account->account_name }}

                                </p>

                            </div>

                        </label>

                    @endforeach

                </div>

                <div class="mt-5 rounded-xl
                            bg-amber-50 p-4
                            text-sm text-amber-800">

                    <p class="font-bold">
                        Before You Transfer
                    </p>

                    <ol class="mt-2 list-decimal space-y-2 pl-5">

                        <li>
                            Open your Mobile Money service.
                        </li>

                        <li>
                            Enter the selected receiving number.
                        </li>

                        <li>
                            Confirm the receiving account name.
                        </li>

                        <li>
                            Transfer the contribution amount.
                        </li>

                        <li>
                            Keep your transaction reference.
                        </li>

                    </ol>

                    <p class="mt-3 font-semibold">
                        Never share your Mobile Money PIN or OTP.
                    </p>

                </div>

            </section>


            {{-- Step 3: Payment Confirmation --}}

            <section class="space-y-5 rounded-2xl
                            border bg-white p-6">

                <div>
                    <h3 class="text-lg font-bold">
                        3. Confirm Your Payment
                    </h3>

                    <p class="mt-1 text-sm text-slate-500">
                        Complete this section only after
                        transferring the money.
                    </p>
                </div>

                <div>

                    <label for="sender_phone"
                           class="mb-2 block text-sm font-semibold">

                        Sender Mobile Money Number

                    </label>

                    <input id="sender_phone"
                           name="sender_phone"
                           type="tel"
                           maxlength="20"
                           value="{{ old('sender_phone') }}"
                           placeholder="024XXXXXXX"
                           required
                           class="w-full rounded-xl
                                  border-slate-300 p-3">

                </div>

                <div>

                    <label for="transaction_reference"
                           class="mb-2 block text-sm font-semibold">

                        Transaction Reference

                    </label>

                    <input id="transaction_reference"
                           name="transaction_reference"
                           value="{{ old('transaction_reference') }}"
                           minlength="5"
                           maxlength="120"
                           placeholder="Reference from your MoMo SMS"
                           required
                           class="w-full rounded-xl
                                  border-slate-300 p-3">

                    <p class="mt-2 text-xs text-slate-500">
                        Enter the reference exactly as shown
                        in your payment confirmation.
                    </p>

                </div>

                <div>

                    <label for="customer_paid_at"
                           class="mb-2 block text-sm font-semibold">

                        Payment Date and Time (Optional)

                    </label>

                    <input id="customer_paid_at"
                           name="customer_paid_at"
                           type="datetime-local"
                           value="{{ old('customer_paid_at') }}"
                           class="w-full rounded-xl
                                  border-slate-300 p-3">

                    <p class="mt-1 text-xs text-slate-500">
                        Ghana local time.
                    </p>

                </div>

                <div>

                    <label for="customer_note"
                           class="mb-2 block text-sm font-semibold">

                        Additional Notes (Optional)

                    </label>

                    <textarea id="customer_note"
                              name="customer_note"
                              maxlength="1000"
                              rows="3"
                              class="w-full rounded-xl
                                     border-slate-300 p-3">{{ old('customer_note') }}</textarea>

                </div>

                <div class="rounded-xl bg-slate-50 p-4">

                    <div class="flex items-center justify-between">

                        <span class="text-sm text-slate-600">
                            Amount Sent
                        </span>

                        <span class="text-xl font-bold
                                     text-emerald-700"
                              x-text="'GHS ' + (
                                  Number(amount) || 0
                              ).toLocaleString('en-GH', {
                                  minimumFractionDigits: 2,
                                  maximumFractionDigits: 2
                              })">
                        </span>

                    </div>

                </div>

                <label class="flex items-start gap-3 text-sm">

                    <input type="checkbox"
                           x-model="confirmed"
                           required
                           class="mt-1 rounded text-emerald-600">

                    <span>
                        I confirm that I have transferred the
                        stated amount to the selected account
                        and that the payment details are correct.
                    </span>

                </label>

                <button type="submit"
                        :disabled="
                            !validAmount
                            || !destination
                            || !confirmed
                            || submitting
                        "
                        class="w-full rounded-xl bg-emerald-600
                               px-5 py-4 font-semibold text-white
                               hover:bg-emerald-700
                               disabled:cursor-not-allowed
                               disabled:opacity-50">

                    <span x-show="!submitting">
                        Submit Payment for Verification
                    </span>

                    <span x-show="submitting" x-cloak>
                        Submitting Payment...
                    </span>

                </button>

                <p class="text-center text-xs text-slate-500">

                    Your contribution will reflect in your savings
                    balance after independent verification.

                </p>

            </section>

        </form>

    @endif

</div>

@endsection
