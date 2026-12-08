
@extends('layouts.customer')

@section('title', 'Savings Statement')

@section('dashboard-content')
<div class="space-y-6">

    <div class="rounded-2xl border bg-white p-6">
        <h1 class="text-2xl font-bold">Savings Statement</h1>
        <p class="mt-2 text-sm text-slate-500">
            {{ $challenge->name }}
            — {{ $challenge->challenge_code }}
        </p>

        <form method="GET" class="mt-6 grid gap-4 sm:grid-cols-3">
            <div>
                <label class="mb-2 block text-sm font-semibold">
                    From
                </label>
                <input type="date" name="from"
                       value="{{ $statement['from']->format('Y-m-d') }}"
                       class="w-full rounded-xl border p-3">
            </div>

            <div>
                <label class="mb-2 block text-sm font-semibold">
                    To
                </label>
                <input type="date" name="to"
                       value="{{ $statement['to']->format('Y-m-d') }}"
                       class="w-full rounded-xl border p-3">
            </div>

            <div class="flex items-end">
                <button class="w-full rounded-xl bg-slate-900 p-3
                               font-semibold text-white">
                    Apply Filter
                </button>
            </div>
        </form>

        <a
            href="{{ route('customer.statements.download', [
                'challenge' => $challenge,
                'from' => $statement['from']->format('Y-m-d'),
                'to' => $statement['to']->format('Y-m-d'),
            ]) }}"
            class="mt-5 inline-flex rounded-xl bg-emerald-600
                   px-5 py-3 text-sm font-semibold text-white"
        >
            Download PDF Statement
        </a>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        @foreach([
            'Opening Contributions' => $statement['opening'],
            'Period Contributions' => $statement['period_total'],
            'Closing Contributions' => $statement['closing'],
        ] as $label => $amount)
            <div class="rounded-2xl border bg-white p-5">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-3 text-2xl font-bold">
                    GHS {{ number_format((float) $amount, 2) }}
                </p>
            </div>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-2xl border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50">
                <tr>
                    <th class="p-4">Posting Date</th>
                    <th class="p-4">Payment Reference</th>
                    <th class="p-4">Receipt</th>
                    <th class="p-4">Amount</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($statement['rows'] as $row)
                    <tr>
                        <td class="p-4">
                            {{ $row['date']->format('d M Y') }}
                        </td>
                        <td class="p-4">{{ $row['payment_code'] }}</td>
                        <td class="p-4">
                            {{ $row['receipt_number'] ?? '—' }}
                        </td>
                        <td class="p-4 font-semibold">
                            GHS {{ number_format((float) $row['amount'], 2) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4"
                            class="p-8 text-center text-slate-500">
                            No verified contributions in this period.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="text-sm text-slate-500">
        Pending payment claims are excluded from verified contribution totals.
        This statement does not represent a withdrawable account balance.
    </p>
</div>
@endsection
