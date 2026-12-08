
<div class="space-y-5">

    <div>
        <h2 class="text-lg font-bold">
            Linked Financial Records
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            Current financial records for investigation.
            These may differ from the original reconciliation snapshot.
        </p>
    </div>

    @if($exception->originalCheck)
        <div class="rounded-2xl border bg-white p-5">
            <h3 class="font-bold">
                Original Reconciliation Evidence
            </h3>

            <dl class="mt-4 grid gap-4 text-sm md:grid-cols-3">
                <div>
                    <dt class="text-slate-500">Check</dt>
                    <dd>{{ $exception->originalCheck->check_code }}</dd>
                </div>

                <div>
                    <dt class="text-slate-500">Result</dt>
                    <dd>{{ ucfirst($exception->originalCheck->result) }}</dd>
                </div>

                <div>
                    <dt class="text-slate-500">Checked At</dt>
                    <dd>
                        {{ $exception->originalCheck->checked_at
                            ->format('d M Y H:i:s') }}
                    </dd>
                </div>
            </dl>

            <pre class="mt-4 overflow-auto rounded-xl bg-slate-50 p-4 text-xs">{{ json_encode(
                $exception->originalCheck->evidence,
                JSON_PRETTY_PRINT
            ) }}</pre>
        </div>
    @endif

    @php
        $panels = [
            'payment' => 'Customer Payment',
            'challenge' => 'Savings Challenge',
            'wallet' => 'Verified Wallet Transaction',
            'reconciliation' => 'Payment Reconciliation',
            'journal' => 'General Ledger Journal',
            'receipt' => 'Payment Receipt',
            'account' => 'General Ledger Account',
        ];
    @endphp

    <div class="grid gap-4 md:grid-cols-2">
        @foreach($panels as $key => $heading)
            @if($financialRecords[$key])
                <div class="rounded-2xl border bg-white p-5">
                    <h3 class="font-bold">{{ $heading }}</h3>

                    <dl class="mt-4 space-y-3 text-sm">
                        @foreach((array) $financialRecords[$key] as $field => $value)
                            @continue(in_array($field, ['metadata', 'description']))

                            <div class="flex justify-between gap-4">
                                <dt class="text-slate-500">
                                    {{ ucwords(str_replace('_', ' ', $field)) }}
                                </dt>
                                <dd class="break-all text-right font-medium">
                                    {{ is_scalar($value) ? $value : '—' }}
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endif
        @endforeach
    </div>

    <div class="rounded-2xl border bg-white">
        <div class="border-b p-5">
            <h3 class="font-bold">General Ledger Entries</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="p-4">Account</th>
                        <th class="p-4">Name</th>
                        <th class="p-4">Side</th>
                        <th class="p-4 text-right">Amount (GHS)</th>
                    </tr>
                </thead>

                <tbody class="divide-y">
                    @forelse($financialRecords['entries'] as $entry)
                        <tr>
                            <td class="p-4">{{ $entry->code }}</td>
                            <td class="p-4">{{ $entry->name }}</td>
                            <td class="p-4 capitalize">{{ $entry->side }}</td>
                            <td class="p-4 text-right">{{ $entry->amount }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-6 text-center text-slate-500">
                                No linked GL entries found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="rounded-2xl border bg-white">
        <div class="border-b p-5">
            <h3 class="font-bold">Customer Subledger</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="p-4">Customer</th>
                        <th class="p-4">Challenge</th>
                        <th class="p-4">Side</th>
                        <th class="p-4 text-right">Amount (GHS)</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($financialRecords['subledger'] as $entry)
                        <tr>
                            <td class="p-4">#{{ $entry->user_id }}</td>
                            <td class="p-4">#{{ $entry->savings_challenge_id }}</td>
                            <td class="p-4">{{ ucfirst($entry->side) }}</td>
                            <td class="p-4 text-right">{{ $entry->amount }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-6 text-center text-slate-500">
                                No customer subledger entries found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="rounded-2xl border bg-white">
        <div class="border-b p-5">
            <h3 class="font-bold">Contribution Allocations</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="p-4">Period</th>
                        <th class="p-4">Due Date</th>
                        <th class="p-4">Allocated (GHS)</th>
                        <th class="p-4">Schedule Status</th>
                    </tr>
                </thead>

                <tbody class="divide-y">
                    @forelse($financialRecords['allocations'] as $allocation)
                        <tr>
                            <td class="p-4">{{ $allocation->period_number }}</td>
                            <td class="p-4">{{ $allocation->due_date }}</td>
                            <td class="p-4">{{ $allocation->amount }}</td>
                            <td class="p-4">{{ ucfirst($allocation->status) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-6 text-center text-slate-500">
                                No linked allocations found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
