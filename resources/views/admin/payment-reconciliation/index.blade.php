
@extends('layouts.admin')

@section('title', 'Payment Reconciliation')
@section('page_heading', 'Payment Reconciliation')

@section('content')

<div class="space-y-6">

    <div class="rounded-2xl border bg-white p-6">
        <h2 class="text-xl font-bold">Match Customer Payments</h2>
        <p class="mt-2 text-sm text-slate-500">
            Match a pending customer payment with a verified,
            unused wallet credit. Matching does not approve payment.
        </p>
    </div>

    @if($errors->any())
        <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
            {{ $errors->first() }}
        </div>
    @endif

    @can('payments.reconcile')
    <form method="POST"
          action="{{ route('admin.payment-reconciliation.store') }}"
          class="space-y-5 rounded-2xl border bg-white p-6">
        @csrf

        <div>
            <label class="mb-2 block text-sm font-semibold">
                Customer Payment
            </label>

            <select name="payment_id" required
                    class="w-full rounded-xl border p-3">
                <option value="">Select payment</option>

                @foreach($payments as $payment)
                    <option value="{{ $payment->id }}">
                        {{ $payment->payment_code }}
                        | {{ $payment->customer->name }}
                        | GHS {{ $payment->amount }}
                        | {{ $payment->transaction_reference }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="mb-2 block text-sm font-semibold">
                Verified Wallet Credit
            </label>

            <select name="wallet_transaction_id" required
                    class="w-full rounded-xl border p-3">
                <option value="">Select wallet credit</option>

                @foreach($credits as $credit)
                    <option value="{{ $credit->id }}">
                        {{ $credit->provider_transaction_id }}
                        | GHS {{ $credit->amount }}
                        | {{ $credit->destination->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <button
            type="submit"
            class="rounded-xl bg-emerald-600 px-6 py-3 font-semibold text-white"
        >
            Verify Match
        </button>
    </form>
    @endcan

    <div class="rounded-2xl border bg-white p-6">
        <h3 class="text-lg font-bold">Unmatched Customer Payments</h3>

        <div class="mt-5 overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="p-3">Reference</th>
                        <th class="p-3">Customer</th>
                        <th class="p-3">Amount</th>
                        <th class="p-3">Destination</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($payments as $payment)
                        <tr>
                            <td class="p-3">
                                {{ $payment->transaction_reference }}
                            </td>
                            <td class="p-3">
                                {{ $payment->customer->name }}
                            </td>
                            <td class="p-3">
                                GHS {{ number_format($payment->amount, 2) }}
                            </td>
                            <td class="p-3">
                                {{ $payment->destination->name }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-6 text-center text-slate-500">
                                No unmatched customer payments.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $payments->links() }}</div>
    </div>

</div>

@endsection
