
@extends('layouts.admin')

@section('title', 'Wallet Transactions')
@section('page_heading', 'Wallet Transactions')

@section('content')

<div class="space-y-6">

    @if($errors->any())
        <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
            {{ $errors->first() }}
        </div>
    @endif

    @can('wallet-transactions.record')
    <form method="POST"
          action="{{ route('admin.wallet-transactions.store') }}"
          class="rounded-2xl border bg-white p-6 space-y-4">
        @csrf

        <h2 class="text-lg font-bold">Record Incoming Wallet Credit</h2>

        <select name="wallet_statement_batch_id"
                required class="w-full rounded-xl border p-3">
            <option value="">Select Statement</option>
            @foreach($batches as $batch)
                <option value="{{ $batch->id }}">
                    {{ $batch->statement_reference }}
                    — {{ $batch->destination->name }}
                </option>
            @endforeach
        </select>

        <div class="grid gap-4 sm:grid-cols-2">
            <input name="provider_transaction_id"
                   placeholder="Provider Transaction ID"
                   required class="rounded-xl border p-3">

            <input name="transaction_reference"
                   placeholder="Customer Reference"
                   class="rounded-xl border p-3">

            <input name="amount" type="number"
                   min="0.01" step="0.01"
                   placeholder="Amount (GHS)"
                   required class="rounded-xl border p-3">

            <input name="sender_phone"
                   placeholder="Sender Phone"
                   class="rounded-xl border p-3">

            <input name="transacted_at"
                   type="datetime-local"
                   required class="rounded-xl border p-3">

            <input
                    name="source_locator"
                    required
                    placeholder="Statement row/page"
                    class="w-56 rounded-lg border p-2 text-sm">
        </div>

        <button class="rounded-xl bg-emerald-600 px-5 py-3 font-semibold text-white">
            Record Transaction
        </button>
    </form>
    @endcan

    <div class="overflow-x-auto rounded-2xl border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50">
                <tr>
                    <th class="p-4">Transaction</th>
                    <th class="p-4">Amount</th>
                    <th class="p-4">Receiving Account</th>
                    <th class="p-4">Status</th>
                    <th class="p-4">Verification</th>
                </tr>
            </thead>

            <tbody class="divide-y">
                @forelse($transactions as $transaction)
                    <tr>
                        <td class="p-4">
                            <p class="font-semibold">
                                {{ $transaction->provider_transaction_id }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ $transaction->transacted_at->format('d M Y H:i') }}
                            </p>
                        </td>

                        <td class="p-4 font-semibold">
                            GHS {{ number_format($transaction->amount, 2) }}
                        </td>

                        <td class="p-4">
                            {{ $transaction->destination->name }}
                        </td>

                        <td class="p-4 capitalize">
                            {{ $transaction->status }}
                        </td>

                        <td class="p-4">
                            @if($transaction->status === 'unverified')

                               @can('wallet-statements.view')
                               @if($transaction->batch)
                                    <a
                                        href="{{ route('admin.wallet-statements.download', $transaction->batch) }}"
                                        class="block text-sm font-semibold text-blue-700"
                                    >
                                        Review Source Statement
                                    </a>
                                @endif
                                @endcan


                                @can('wallet-transactions.verify')
                                    <form method="POST"
                                          action="{{ route('admin.wallet-transactions.verify', $transaction) }}"
                                          class="space-y-2">
                                        @csrf
                                        @method('PATCH')

                                        <input
                                            type="text"
                                            name="source_locator"
                                            required
                                            maxlength="200"
                                            value="{{ old('source_locator') }}"
                                            placeholder="Page / row in statement (e.g., Page 2, Row 14)"
                                            class="w-56 rounded-lg border p-2 text-sm"
                                        />

                                        <textarea
                                            name="verification_note"
                                            required
                                            minlength="10"
                                            rows="2"
                                            placeholder="Evidence reviewed"
                                            class="w-56 rounded-lg border p-2"
                                        ></textarea>

                                        <button class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white">
                                            Verify
                                        </button>
                                    </form>
                                @endcan
                            @else
                                <span class="text-sm text-slate-500">
                                    {{ $transaction->verifier?->name ?? '—' }}
                                </span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="p-8 text-center text-slate-500">
                            No wallet transactions recorded.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $transactions->links() }}
</div>

@endsection
