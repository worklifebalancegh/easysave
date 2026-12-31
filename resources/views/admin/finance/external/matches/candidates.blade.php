
@extends('layouts.admin')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">

    <div>
        <h1 class="text-2xl font-bold">
            Identify Transaction Match
        </h1>

        <p class="text-sm text-gray-500">
            {{ $transaction->provider_transaction_id }}
        </p>
    </div>

    <div class="rounded-xl border bg-white p-5">
        <p class="text-sm text-gray-500">
            External Transaction Amount
        </p>

        <p class="mt-2 text-3xl font-bold text-emerald-700">
            GHS {{ $transaction->amount }}
        </p>

        <p class="mt-2 text-sm">
            {{ $transaction->account->account_name }}
        </p>
    </div>

    @if($transaction->direction->value === 'debit')
        <p class="rounded-lg border bg-amber-50 p-3 text-sm">Test payout reconciliation only. A matching debit requires the exact source, amount, reference and an already sealed settlement. Uncertain transfers remain blocked.</p>
    @endif

    @forelse($candidates as $candidate)

        <form method="POST"
              action="{{ route(
                  'admin.finance.external.matches.store',
                  $transaction
              ) }}"
              class="space-y-4 rounded-xl border bg-white p-5">

            @csrf

            <input type="hidden"
                   name="ledger_entry_id"
                   value="{{ $candidate->ledger_entry_id }}">

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="text-sm text-gray-500">
                        Payment / Payout Reference
                    </p>

                    <p class="font-semibold">
                        {{ $candidate->payment_code }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">
                        Ledger Amount
                    </p>

                    <p class="font-semibold">
                        GHS {{ $candidate->amount }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">
                        Journal Reference
                    </p>

                    <p class="break-all">
                        {{ $candidate->event_key }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">
                        Provider Reference
                    </p>

                    <p>{{ $candidate->provider_transaction_id }}</p>
                </div>
            </div>

            <textarea name="notes"
                      required
                      minlength="20"
                      rows="4"
                      placeholder="Document supporting matching evidence..."
                      class="w-full rounded-lg border-gray-300"></textarea>

            <button class="rounded-lg bg-emerald-700 px-5 py-2 text-white">
                Submit Matching Proposal
            </button>
        </form>

    @empty
        <div class="rounded-xl border bg-white p-8 text-center">
            <h2 class="font-semibold">
                No Eligible Matching Candidate
            </h2>

            <p class="mt-2 text-sm text-gray-500">
                Investigate the provider reference, payment or payout evidence
                and corresponding financial journal.
            </p>
        </div>
    @endforelse

</div>
@endsection
