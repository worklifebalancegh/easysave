
@extends('layouts.admin')

@section('title', 'Financial Exceptions')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold">Financial Exceptions</h1>
        <p class="text-sm text-slate-500">
            Investigate and track financial discrepancies.
        </p>
    </div>

    <form method="GET"
          class="grid gap-3 rounded-2xl border bg-white p-5 md:grid-cols-5">

        <select name="status" class="rounded-lg border p-2 text-sm">
            <option value="">All statuses</option>
            @foreach(['open', 'investigating', 'pending_approval', 'resolved'] as $status)
                <option value="{{ $status }}"
                    @selected(($filters['status'] ?? '') === $status)>
                    {{ ucwords(str_replace('_', ' ', $status)) }}
                </option>
            @endforeach
        </select>

        <select name="severity" class="rounded-lg border p-2 text-sm">
            <option value="">All severities</option>
            @foreach(['low', 'medium', 'high', 'critical'] as $severity)
                <option value="{{ $severity }}"
                    @selected(($filters['severity'] ?? '') === $severity)>
                    {{ ucfirst($severity) }}
                </option>
            @endforeach
        </select>

        <input name="code" value="{{ $filters['code'] ?? '' }}"
               placeholder="Exception code"
               class="rounded-lg border p-2 text-sm">

        <input type="date" name="date"
               value="{{ $filters['date'] ?? '' }}"
               class="rounded-lg border p-2 text-sm">

        <button class="rounded-lg bg-emerald-700 px-4 py-2
                       font-semibold text-white">
            Apply Filters
        </button>
    </form>

    <div class="overflow-x-auto rounded-2xl border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-slate-500">
                <tr>
                    <th class="p-4">ID</th>
                    <th class="p-4">Date</th>
                    <th class="p-4">Exception</th>
                    <th class="p-4">Severity</th>
                    <th class="p-4">Reference</th>
                    <th class="p-4">Status</th>
                    <th class="p-4"></th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($exceptions as $exception)
                    <tr>
                        <td class="p-4">#{{ $exception->id }}</td>
                        <td class="p-4">
                            {{ $exception->run?->as_of_date?->format('d M Y') }}
                        </td>
                        <td class="p-4">
                            <p class="font-semibold">
                                {{ $exception->exception_code }}
                            </p>
                            <p class="mt-1 max-w-xs text-xs text-slate-500">
                                {{ $exception->description }}
                            </p>
                        </td>
                        <td class="p-4 uppercase">
                            {{ $exception->severity }}
                        </td>
                        <td class="p-4 font-mono text-xs">
                            {{ $exception->reference_type }}
                            #{{ $exception->reference_id }}
                        </td>
                        <td class="p-4 capitalize">
                            {{ str_replace('_', ' ', $exception->status) }}
                        </td>
                        <td class="p-4">
                            <a href="{{ route(
                                'admin.finance.exceptions.show',
                                $exception
                            ) }}"
                               class="font-semibold text-emerald-700">
                                Investigate
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7"
                            class="p-8 text-center text-slate-500">
                            No exceptions match your filters.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $exceptions->links() }}</div>
    </div>
</div>
@endsection
