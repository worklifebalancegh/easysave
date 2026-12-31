
@extends('layouts.admin')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">
                {{ $statement->account->account_name }}
            </h1>

            <p class="text-sm text-gray-500">
                {{ $statement->statement_reference }}
            </p>

            <p class="mt-2 text-sm font-medium">
                {{ $statement->period_start_at->format('d M Y') }}
                —
                {{ $statement->period_end_at->subSecond()->format('d M Y') }}
            </p>
        </div>

        @can('finance.statements.download')
            <a href="{{ route(
                'admin.finance.external.statements.download',
                $statement
            ) }}"
               class="rounded-lg border px-4 py-2 text-sm">
                Download Source
            </a>
        @endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

        @foreach([
            'Opening Balance' => $statement->opening_balance,
            'Total Credits' => $statement->total_credits,
            'Total Debits' => $statement->total_debits,
            'Closing Balance' => $statement->closing_balance,
        ] as $label => $amount)

            <div class="rounded-xl border bg-white p-5">
                <p class="text-sm text-gray-500">
                    {{ $label }}
                </p>

                <p class="mt-2 break-all text-xl font-bold">
                    GHS {{ $amount }}
                </p>
            </div>

        @endforeach
    </div>

    <div class="rounded-xl border bg-white p-5">
        <p class="text-sm text-gray-500">Statement Status</p>

        <p class="mt-2 font-semibold">
            {{ str_replace('_', ' ', ucfirst($statement->status->value)) }}
        </p>
    </div>

    @can('finance.statements.verify')

        @if(
            $statement->status->value === 'pending_verification'
            && (int) $statement->imported_by !== (int) auth()->id()
        )

            <form method="POST"
                  action="{{ route(
                      'admin.finance.external.statements.verify',
                      $statement
                  ) }}"
                  class="space-y-4 rounded-xl border bg-white p-5">

                @csrf

                <h2 class="font-semibold">
                    Independent Statement Verification
                </h2>

                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox"
                           name="source_confirmed"
                           value="1"
                           required>

                    I have independently confirmed the official
                    provider statement and its transaction contents.
                </label>

                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox"
                           name="opening_balance_confirmed"
                           value="1">

                    I have independently confirmed the initial
                    opening balance where applicable.
                </label>

                <textarea name="notes"
                          required
                          minlength="20"
                          rows="4"
                          placeholder="Document verification evidence..."
                          class="w-full rounded-lg border-gray-300"></textarea>

                <button class="rounded-lg bg-emerald-700 px-5 py-2 text-white">
                    Verify Statement
                </button>
            </form>

            <form method="POST"
                  action="{{ route(
                      'admin.finance.external.statements.reject',
                      $statement
                  ) }}"
                  class="space-y-4 rounded-xl border bg-white p-5">

                @csrf

                <textarea name="reason"
                          required
                          minlength="20"
                          placeholder="Reason for rejection"
                          class="w-full rounded-lg border-gray-300"></textarea>

                <button class="rounded-lg bg-red-700 px-5 py-2 text-white">
                    Reject Statement
                </button>
            </form>

        @endif
    @endcan

    @can('finance.external-reconciliation.run')
        @if($statement->status->value === 'verified')
            <form method="POST"
                  action="{{ route(
                      'admin.finance.external.reconciliation.run',
                      $statement
                  ) }}">
                @csrf

                <button class="rounded-lg bg-emerald-700 px-5 py-2 text-white">
                    Run External Reconciliation
                </button>
            </form>
        @endif
    @endcan



    @if($originalEvidence)
        @if(auth()->user()->can('finance.statements.download') || auth()->user()->can('finance.statements.verify'))
            <section class="rounded-xl border bg-white p-5">
                <h2 class="font-semibold">Original Provider Evidence</h2>
                <p class="mt-2 break-all text-xs text-slate-500">SHA-256: {{ $originalEvidence->sha256_hash }}</p>
                <a class="mt-3 inline-block font-medium text-emerald-700" href="{{ route('admin.finance.external.statements.evidence.download-original',$statement) }}">Download Original Evidence</a>
            </section>
        @endif
    @endif

    @can('finance.statements.import')

        @if($statement->status->value === 'pending_verification' && !$originalEvidence && (int)$statement->imported_by === (int)auth()->id())

            <form method="POST"
                  enctype="multipart/form-data"
                  action="{{ route(
                      'admin.finance.external.statements.evidence.original',
                      $statement
                  ) }}"
                  class="space-y-4 rounded-xl border bg-white p-5">

                @csrf

                <h2 class="font-semibold">
                    Original Provider Statement
                </h2>

                <p class="text-sm text-gray-500">
                    Attach the original document obtained from the bank
                    or Mobile Money provider before normalization.
                </p>

                <input type="file"
                       name="original_statement"
                       accept=".pdf,.csv,.txt"
                       required
                       class="w-full rounded-lg border p-3">

                <button class="rounded-lg bg-emerald-700 px-5 py-2 text-white">
                    Attach Original Evidence
                </button>

            </form>

        @endif

    @endcan


    <div class="overflow-hidden rounded-xl border bg-white">
        <h2 class="border-b p-5 font-semibold">
            Statement Transactions
        </h2>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="p-4">Date</th>
                        <th class="p-4">Reference</th>
                        <th class="p-4">Direction</th>
                        <th class="p-4">Amount</th>
                        <th class="p-4">Match Status</th>
                        <th class="p-4">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y">
                    @forelse($transactions as $transaction)
                        <tr>
                            <td class="p-4">
                                {{ $transaction->transaction_at->format('d M Y H:i') }}
                            </td>

                            <td class="p-4">
                                {{ $transaction->provider_transaction_id }}
                            </td>

                            <td class="p-4">
                                {{ ucfirst($transaction->direction->value) }}
                            </td>

                            <td class="p-4 font-medium">
                                GHS {{ $transaction->amount }}
                            </td>

                            <td class="p-4">
                                {{ $transaction->match ? 'Match recorded' : 'Unmatched' }}
                            </td>

                            <td class="p-4">
                                @can('finance.external-matches.create')
                                    @if(
                                        !$transaction->match
                                        && $statement->status->value === 'verified'
                                    )
                                        <a href="{{ route(
                                            'admin.finance.external.matches.candidates',
                                            $transaction
                                        ) }}"
                                           class="font-medium text-emerald-700">
                                            Find Match
                                        </a>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6"
                                class="p-8 text-center text-gray-500">
                                No statement transactions.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t p-4">
            {{ $transactions->links() }}
        </div>
    </div>
</div>
@endsection
