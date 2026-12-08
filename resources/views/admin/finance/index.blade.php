
@extends('layouts.admin')

@section('title', 'Financial Management')

@section('content')

<div class="space-y-8">

    <div>
        <h1 class="text-2xl font-bold text-slate-900">
            Financial Management
        </h1>

        <p class="mt-2 text-sm text-slate-500">
            Monitor financial postings, customer liabilities,
            reconciliation results and audit exceptions.
        </p>
    </div>

    {{-- Overview --}}
    <div class="grid gap-4 md:grid-cols-3">

        <div class="rounded-2xl border bg-white p-6">
            <p class="text-sm text-slate-500">
                Customers with Ledger Activity
            </p>

            <p class="mt-3 text-3xl font-bold">
                {{ number_format($totalCustomers) }}
            </p>
        </div>

        <div class="rounded-2xl border bg-white p-6">
            <p class="text-sm text-slate-500">
                Open Reconciliation Exceptions
            </p>

            <p class="mt-3 text-3xl font-bold
                      {{ $openExceptions ? 'text-red-600' : 'text-emerald-600' }}">
                {{ number_format($openExceptions) }}
            </p>
        </div>

        <div class="rounded-2xl border bg-white p-6">
            <p class="text-sm text-slate-500">
                Latest Reconciliation
            </p>

            <p class="mt-3 text-lg font-bold capitalize">
                {{ $latestRun
                    ? str_replace('_', ' ', $latestRun->status)
                    : 'Not Run' }}
            </p>

            @if($latestRun)
                <p class="mt-2 text-xs text-slate-500">
                    {{ $latestRun->as_of_date }}
                </p>
            @endif
        </div>

    </div>

    {{-- Navigation --}}
    <div class="grid gap-4 md:grid-cols-3">

        @can('finance.ledger.view')
            <a href="{{ route('admin.finance.ledger') }}"
               class="rounded-2xl border bg-white p-6
                      transition hover:border-emerald-500">
                <h3 class="font-bold">General Ledger</h3>
                <p class="mt-2 text-sm text-slate-500">
                    View journal entries and financial postings.
                </p>
            </a>
        @endcan

        @can('finance.customer-balances.view')
            <a href="{{ route('admin.finance.customers') }}"
               class="rounded-2xl border bg-white p-6
                      transition hover:border-emerald-500">
                <h3 class="font-bold">Customer Liabilities</h3>
                <p class="mt-2 text-sm text-slate-500">
                    Review balances by customer and challenge.
                </p>
            </a>
        @endcan

        @can('finance.reconciliation.view')
            <div class="rounded-2xl border bg-white p-6">
                <h3 class="font-bold">Reconciliation</h3>
                <p class="mt-2 text-sm text-slate-500">
                    Review reconciliation runs and exceptions.
                </p>
            </div>
        @endcan

    </div>

    {{-- Recent Journals --}}
    <div class="overflow-hidden rounded-2xl border bg-white">

        <div class="border-b p-6">
            <h2 class="text-lg font-bold">
                Recent Ledger Transactions
            </h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">

                <thead class="bg-slate-50 text-slate-500">
                    <tr>
                        <th class="p-4">Journal ID</th>
                        <th class="p-4">Type</th>
                        <th class="p-4">Description</th>
                        <th class="p-4">Entries</th>
                        <th class="p-4">Posted At</th>
                    </tr>
                </thead>

                <tbody class="divide-y">

                    @forelse($recentJournals as $journal)
                        <tr>
                            <td class="p-4 font-semibold">
                                #{{ $journal->id }}
                            </td>

                            <td class="p-4 capitalize">
                                {{ str_replace('_', ' ', $journal->transaction_type) }}
                            </td>

                            <td class="p-4">
                                {{ $journal->description }}
                            </td>

                            <td class="p-4">
                                {{ $journal->entries_count }}
                            </td>

                            <td class="p-4">
                                {{ $journal->posted_at?->format('d M Y H:i') }}
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="5"
                                class="p-8 text-center text-slate-500">
                                No ledger transactions available.
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>
    </div>

</div>

@endsection
