
@extends('layouts.admin')

@section('title', 'Reconciliation Run')

@section('content')
<div class="space-y-6">
    <div>
        <a href="{{ route('admin.finance.reconciliation.index') }}"
           class="text-sm text-emerald-700">
            Back to Reconciliation
        </a>

        <h1 class="mt-3 text-2xl font-bold">
            Reconciliation — {{ $run->as_of_date->format('d M Y') }}
        </h1>

        <p class="mt-1 font-mono text-xs text-slate-500">
            {{ $run->run_reference }}
        </p>
    </div>

    <div class="grid gap-4 md:grid-cols-4">
        @foreach([
            'Status' => str_replace('_', ' ', $run->status),
            'Total Checks' => number_format($run->total_checks),
            'Passed' => number_format($run->passed_checks),
            'Failed' => number_format($run->failed_checks),
        ] as $label => $value)
            <div class="rounded-2xl border bg-white p-5">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-xl font-bold capitalize">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="rounded-2xl border bg-white p-5">
        <h2 class="font-bold">Run Information</h2>
        <dl class="mt-4 grid gap-4 text-sm md:grid-cols-2">
            <div>
                <dt class="text-slate-500">Initiated By</dt>
                <dd>{{ $run->officer?->name ?? 'System' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">Completed At</dt>
                <dd>
                    {{ $run->completed_at?->format('d M Y H:i') ?? 'In progress' }}
                </dd>
            </div>
            <div>
                <dt class="text-slate-500">Scope</dt>
                <dd>{{ $run->summary['scope'] ?? 'Not specified' }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">External Wallet Verified</dt>
                <dd>
                    {{ ($run->summary['external_wallet_balance_verified'] ?? false)
                        ? 'Yes' : 'No' }}
                </dd>
            </div>
        </dl>
    </div>


<div class="rounded-2xl border bg-white">
    <div class="border-b p-5">
        <h2 class="font-bold">
            Individual Reconciliation Checks
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            Permanent evidence of checks executed during this run.
        </p>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50">
                <tr>
                    <th class="p-4">Check</th>
                    <th class="p-4">Reference</th>
                    <th class="p-4">Expected</th>
                    <th class="p-4">Actual</th>
                    <th class="p-4">Result</th>
                </tr>
            </thead>

            <tbody class="divide-y">
                @forelse($checks as $check)
                    <tr>
                        <td class="p-4">
                            {{ $check->check_code }}
                        </td>

                        <td class="p-4 text-xs">
                            {{ $check->reference_type }}
                            #{{ $check->reference_id }}
                        </td>

                        <td class="p-4">
                            {{ $check->expected_amount ?? '—' }}
                        </td>

                        <td class="p-4">
                            {{ $check->actual_amount ?? '—' }}
                        </td>

                        <td class="p-4">
                            <span @class([
                                'font-semibold',
                                'text-emerald-700' => $check->result === 'passed',
                                'text-red-700' => $check->result === 'failed',
                                'text-amber-700' => $check->result === 'not_evaluated',
                            ])>
                                {{ ucwords(str_replace('_', ' ', $check->result)) }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5"
                            class="p-8 text-center text-slate-500">
                            No individual check evidence is available.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4">
        {{ $checks->links() }}
    </div>
</div>


    <div class="rounded-2xl border bg-white">
        <div class="border-b p-5">
            <h2 class="font-bold">Detected Exceptions</h2>
        </div>

        <div class="divide-y">
            @forelse($exceptions as $exception)
                <a href="{{ route(
                    'admin.finance.exceptions.show',
                    $exception
                ) }}"
                   class="block p-5 hover:bg-slate-50">
                    <div class="flex flex-wrap justify-between gap-3">
                        <div>
                            <p class="font-semibold">
                                {{ $exception->exception_code }}
                            </p>
                            <p class="mt-1 text-sm text-slate-500">
                                {{ $exception->description }}
                            </p>
                        </div>
                        <span class="text-sm capitalize">
                            {{ str_replace('_', ' ', $exception->status) }}
                        </span>
                    </div>
                </a>
            @empty
                <p class="p-6 text-sm text-slate-500">
                    No exceptions recorded for this run.
                </p>
            @endforelse
        </div>

        <div class="p-4">{{ $exceptions->links() }}</div>
    </div>


</div>
@endsection
