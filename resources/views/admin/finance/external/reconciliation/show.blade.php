
@extends('layouts.admin')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">

    <div>
        <h1 class="text-2xl font-bold">
            External Reconciliation Report
        </h1>

        <p class="text-sm text-gray-500">
            {{ $run->run_reference }}
        </p>
    </div>

    <div class="rounded-xl border bg-white p-6">
        <p class="text-sm text-gray-500">
            Reconciliation Status
        </p>

        <h2 class="mt-2 text-2xl font-bold
            {{ $run->status === 'reconciled'
                ? 'text-emerald-700'
                : 'text-red-700' }}">

            {{ ucfirst($run->status) }}

        </h2>

        <p class="mt-2 text-sm">
            {{ $run->statement->account->account_name }}
        </p>

        <p class="text-sm text-gray-500">
            Completed: {{ $run->completed_at->format('d M Y H:i') }}
        </p>
    </div>

    <div class="overflow-hidden rounded-xl border bg-white">
        <h2 class="border-b p-5 font-semibold">
            Balance Comparison
        </h2>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="p-4">Balance</th>
                        <th class="p-4">Provider</th>
                        <th class="p-4">General Ledger</th>
                        <th class="p-4">Difference</th>
                    </tr>
                </thead>

                <tbody class="divide-y">
                    <tr>
                        <td class="p-4">Opening</td>
                        <td class="p-4">
                            GHS {{ $run->provider_opening_balance }}
                        </td>
                        <td class="p-4">
                            GHS {{ $run->gl_opening_balance }}
                        </td>
                        <td class="p-4 font-semibold">
                            GHS {{ $run->opening_difference }}
                        </td>
                    </tr>

                    <tr>
                        <td class="p-4">Closing</td>
                        <td class="p-4">
                            GHS {{ $run->provider_closing_balance }}
                        </td>
                        <td class="p-4">
                            GHS {{ $run->gl_closing_balance }}
                        </td>
                        <td class="p-4 font-semibold">
                            GHS {{ $run->closing_difference }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">

        @foreach([
            'Total Transactions' => $run->total_transactions,
            'Matched Transactions' => $run->matched_transactions,
            'Unmatched Transactions' => $run->unmatched_transactions,
            'Unmatched GL Entries' => $run->unmatched_gl_entries,
        ] as $label => $value)

            <div class="rounded-xl border bg-white p-5">
                <p class="text-sm text-gray-500">
                    {{ $label }}
                </p>

                <p class="mt-2 text-3xl font-bold">
                    {{ number_format($value) }}
                </p>
            </div>

        @endforeach

    </div>


    @if(array_key_exists('source_close_ready', $run->summary ?? []))
        <section class="rounded-xl border bg-white p-5 space-y-3">
            <h2 class="font-semibold">Payout Reconciliation &amp; Source Close Readiness</h2>
            <p class="font-bold {{ $run->summary['source_close_ready'] ? 'text-emerald-700' : 'text-red-700' }}">
                {{ $run->summary['source_close_ready'] ? 'Account snapshot ready for review' : 'Account close blocked' }}
            </p>
            <dl class="grid gap-3 sm:grid-cols-2 text-sm">
                <div><dt>Statement debits</dt><dd class="font-semibold">{{ $run->summary['statement_debits'] }}</dd></div>
                <div><dt>Matched test payouts</dt><dd class="font-semibold">{{ $run->summary['matched_test_payout_debits'] }} · GHS {{ $run->summary['matched_test_payout_amount'] }}</dd></div>
                <div><dt>Outstanding source instructions at cutoff</dt><dd class="font-semibold">{{ $run->summary['outstanding_source_instructions'] }}</dd></div>
                <div><dt>Reservations without source at cutoff (all accounts)</dt><dd class="font-semibold">{{ $run->summary['unassigned_reservations_all_sources'] }}</dd></div>
            </dl>
            <p class="text-sm text-slate-600">This immutable report is a point-in-time account check, not a global financial close or actual provider payout certification. Re-run after corrections. Uncertain payouts remain blocked.</p>
        </section>
    @endif

<div class="overflow-hidden rounded-xl border bg-white">

    <h2 class="border-b p-5 font-semibold">
        Detailed Reconciliation Findings
    </h2>

    <div class="divide-y">

        @forelse($findings as $finding)

            <div class="space-y-2 p-5">

                <div class="flex flex-wrap justify-between gap-3">

                    <p class="font-semibold">
                        {{ $finding->exception_code }}
                    </p>

                    <p class="text-xs font-medium text-red-700">
                        {{ strtoupper($finding->severity) }}
                    </p>

                </div>

                <p class="text-sm">
                    {{ $finding->description }}
                </p>

                <p class="text-xs text-gray-500">
                    {{ $finding->subject_type }}
                    #{{ $finding->subject_id }}
                </p>

                @if(isset($finding->evidence['payout_id']))
                    <p class="text-sm">Payout #{{ $finding->evidence['payout_id'] }} · {{ $finding->evidence['current_status'] ?? $finding->evidence['instruction_status'] ?? '' }}</p>
                @endif
                @if(isset($finding->evidence['event_key']))
                    <p class="text-xs break-all">Journal: {{ $finding->evidence['event_key'] }}</p>
                @endif
                @if($finding->expected_amount !== null)

                    <div class="grid gap-3 text-sm sm:grid-cols-2">

                        <p>
                            Expected:
                            GHS {{ $finding->expected_amount }}
                        </p>

                        <p>
                            Actual:
                            GHS {{ $finding->actual_amount ?? '—' }}
                        </p>

                    </div>

                @endif

            </div>

        @empty

            <p class="p-8 text-center text-gray-500">
                No findings recorded for this run.
            </p>

        @endforelse

    </div>

    <div class="border-t p-4">
        {{ $findings->links() }}
    </div>

</div>


    <div class="rounded-xl border bg-white p-5">
        <h2 class="font-semibold">Reconciliation Evidence</h2>

        <p class="mt-3 break-all text-sm text-gray-500">
            Statement hash:
            {{ $run->summary['statement_source_hash'] ?? 'Unavailable' }}
        </p>

        <p class="mt-2 text-sm text-gray-500">
            Engine version:
            {{ $run->summary['engine_version'] ?? 'Unavailable' }}
        </p>
    </div>

</div>
@endsection
