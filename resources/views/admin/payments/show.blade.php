
@extends('layouts.admin')

@section('title', 'Payment Verification')
@section('page_heading', 'Payment Verification')

@section('content')

<div class="mx-auto max-w-5xl space-y-6">

    <div class="rounded-2xl border border-slate-200 bg-white p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold">
                    {{ $payment->payment_code }}
                </h2>
                <p class="mt-2 text-sm text-slate-500">
                    {{ $payment->recorded_by_staff_id ? 'Staff-recorded Mobile Money payment' : 'Customer-submitted Mobile Money payment' }}
                </p>
            </div>

            <span class="rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold capitalize">
                {{ $payment->status }}
            </span>
        </div>

        <div class="mt-6 grid gap-5 sm:grid-cols-2">
            <div>
                <p class="text-xs text-slate-500">Customer</p>
                <p class="font-semibold">{{ $payment->customer->name }}</p>
            </div>

            @if($payment->recorded_by_staff_id)
                <div>
                    <p class="text-xs text-slate-500">Recorded on behalf by</p>
                    <p class="font-semibold">{{ $payment->recordedByStaff?->name ?? 'Officer #'.$payment->recorded_by_staff_id }}</p>
                    <p class="text-xs text-slate-500">{{ $payment->submitted_at?->timezone('Africa/Accra')->format('d M Y, H:i') }}</p>
                </div>
            @endif
            <div>
                <p class="text-xs text-slate-500">Amount Claimed</p>
                <p class="text-2xl font-bold">
                    GHS {{ number_format($payment->amount, 2) }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">Sender Number</p>
                <p class="font-semibold">{{ $payment->sender_phone }}</p>
            </div>

            <div>
                <p class="text-xs text-slate-500">Transaction Reference</p>
                <p class="break-all font-semibold">
                    {{ $payment->transaction_reference }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">Receiving Account</p>
                <p class="font-semibold">
                    {{ $payment->destination->account_name }}
                </p>
                <p class="text-sm">{{ $payment->destination->phone_number }}</p>
            </div>

            <div>
                <p class="text-xs text-slate-500">Reported payment date (Ghana time)</p>
                <p class="font-semibold">{{ $payment->customer_paid_at?->timezone('Africa/Accra')->format('d M Y, H:i') ?? 'Not provided' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-500">Savings Challenge</p>
                <p class="font-semibold">
                    {{ $payment->challenge->name }}
                </p>
            </div>
        </div>
        @if(filled($payment->customer_note))
            <div class="mt-5 border-t pt-4">
                <p class="text-xs font-medium text-slate-500">Payment note</p>
                <p class="mt-1 whitespace-pre-line break-words text-sm text-slate-700">{{ $payment->customer_note }}</p>
            </div>
        @endif
    </div>

    @if($payment->status === 'pending')

        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <h3 class="font-bold text-amber-900">
                Verify Before Approving
            </h3>
            <p class="mt-2 text-sm leading-6 text-amber-800">
                Open the official receiving wallet statement using your
                authorized finance process. Confirm the transaction exists,
                was credited to the correct account, matches the amount,
                and has not already been used for another payment.
            </p>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">

            @can('payments.approve')
                @if($payment->recorded_by_staff_id !== null && (int) $payment->recorded_by_staff_id === (int) auth()->id())
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                        You recorded this payment. Another authorized officer must approve it.
                    </div>
                @elseif(!$payment->reconciliation)
                    <div class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-700">
                        <p class="font-semibold">Reconciliation required</p>
                        <p class="mt-2">Match this claim to an independently verified wallet credit before approval.</p>
                        @can('payments.reconcile')
                            <a href="{{ route('admin.payment-reconciliation.index') }}" class="mt-3 inline-block font-semibold text-emerald-700">Open payment reconciliation &rarr;</a>
                        @endcan
                    </div>
                @else
                <form
                    method="POST"
                    action="{{ route('admin.payments.approve', $payment) }}"
                    class="space-y-4 rounded-2xl border border-emerald-200 bg-white p-6"
                >
                    @csrf
                    @method('PATCH')

                    <h3 class="text-lg font-bold text-emerald-800">
                        Approve Payment
                    </h3>

                    <p class="rounded-lg bg-slate-50 p-3 text-sm text-slate-700">
                        Wallet transaction: {{ $payment->reconciliation->walletTransaction?->provider_transaction_id ?? 'Unavailable' }}
                    </p>

                    <label class="flex items-start gap-3 text-sm">
                        <input type="checkbox"
                               name="confirmed_received"
                               value="1"
                               required
                               class="mt-1">

                        <span>
                            I confirm this credit has been independently
                            verified in the official receiving account.
                        </span>
                    </label>

                    <button
                        type="submit"
                        class="w-full rounded-xl bg-emerald-600 px-5 py-3 font-semibold text-white"
                    >
                        Approve & Post Contribution
                    </button>
                </form>
                @endif
            @endcan

            @can('payments.reject')
                <form
                    method="POST"
                    action="{{ route('admin.payments.reject', $payment) }}"
                    class="space-y-4 rounded-2xl border border-red-200 bg-white p-6"
                >
                    @csrf
                    @method('PATCH')

                    <h3 class="text-lg font-bold text-red-800">
                        Reject Payment
                    </h3>

                    <textarea
                        name="reason"
                        rows="4"
                        minlength="10"
                        maxlength="1000"
                        required
                        placeholder="Explain the reason for rejection"
                        class="w-full rounded-xl border border-slate-300 p-3"
                    ></textarea>

                    <button
                        type="submit"
                        class="w-full rounded-xl bg-red-600 px-5 py-3 font-semibold text-white"
                    >
                        Reject Payment
                    </button>
                </form>
            @endcan

        </div>
    @endif

</div>

@endsection
