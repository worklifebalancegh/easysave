
@extends('layouts.admin')

@section('title', 'Financial Reconciliation')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">
                Financial Reconciliation
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Monitor internal accounting checks and investigate
                financial discrepancies.
            </p>
        </div>

        <a href="{{ route('admin.finance.exceptions.index') }}"
           class="rounded-xl bg-emerald-700 px-4 py-2
                  text-sm font-semibold text-white
                  hover:bg-emerald-800">
            View Exceptions
        </a>
    </div>

    <div class="grid gap-4 md:grid-cols-4">

        <div class="rounded-2xl border bg-white p-5">
            <p class="text-sm text-slate-500">Latest Run</p>
            <p class="mt-2 text-lg font-bold capitalize">
                {{ $latestRun
                    ? str_replace('_', ' ', $latestRun->status)
                    : 'Not Run' }}
            </p>
        </div>

        <div class="rounded-2xl border bg-white p-5">
            <p class="text-sm text-slate-500">Checks Passed</p>
            <p class="mt-2 text-2xl font-bold text-emerald-700">
                {{ number_format($latestRun?->passed_checks ?? 0) }}
            </p>
        </div>

        <div class="rounded-2xl border bg-white p-5">
            <p class="text-sm text-slate-500">Checks Failed</p>
            <p class="mt-2 text-2xl font-bold text-red-600">
                {{ number_format($latestRun?->failed_checks ?? 0) }}
            </p>
        </div>

        <div class="rounded-2xl border bg-white p-5">
            <p class="text-sm text-slate-500">Unresolved Exceptions</p>
            <p class="mt-2 text-2xl font-bold">
                {{ number_format($openExceptions) }}
            </p>
            <p class="mt-1 text-xs text-amber-700">
                {{ number_format($pendingApprovals) }}
                awaiting independent approval
            </p>
        </div>
    </div>

    <div class="rounded-2xl border bg-white">
        <div class="border-b p-5">
            <h2 class="font-bold">Reconciliation History</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-500">
                    <tr>
                        <th class="p-4">Date</th>
                        <th class="p-4">Reference</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Checks</th>
                        <th class="p-4">Failed</th>
                        <th class="p-4">Officer</th>
                        <th class="p-4"></th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($runs as $run)
                        <tr>
                            <td class="p-4">
                                {{ $run->as_of_date->format('d M Y') }}
                            </td>
                            <td class="p-4 font-mono text-xs">
                                {{ $run->run_reference }}
                            </td>
                            <td class="p-4 capitalize">
                                {{ str_replace('_', ' ', $run->status) }}
                            </td>
                            <td class="p-4">{{ $run->total_checks }}</td>
                            <td class="p-4">{{ $run->failed_checks }}</td>
                            <td class="p-4">
                                {{ $run->officer?->name ?? 'System' }}
                            </td>
                            <td class="p-4">
                                <a class="font-semibold text-emerald-700"
                                   href="{{ route(
                                       'admin.finance.reconciliation.show',
                                       $run
                                   ) }}">
                                    View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7"
                                class="p-8 text-center text-slate-500">
                                No reconciliation runs recorded.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4">
            {{ $runs->links() }}
        </div>
    </div>

    <div class="rounded-2xl border bg-white">
        <div class="border-b p-5">
            <h2 class="font-bold">Recent Unresolved Exceptions</h2>
        </div>

        <div class="divide-y">
            @forelse($recentExceptions as $exception)
                <a href="{{ route(
                        'admin.finance.exceptions.show',
                        $exception
                    ) }}"
                   class="flex items-center justify-between
                          gap-4 p-4 hover:bg-slate-50">
                    <div>
                        <p class="font-semibold">
                            {{ $exception->exception_code }}
                        </p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $exception->description }}
                        </p>
                    </div>
                    <span class="text-xs font-semibold uppercase
                                 text-amber-700">
                        {{ str_replace('_', ' ', $exception->status) }}
                    </span>
                </a>
            @empty
                <p class="p-6 text-sm text-slate-500">
                    No unresolved exceptions recorded.
                </p>
            @endforelse
        </div>
    </div>
</div>
@endsection
