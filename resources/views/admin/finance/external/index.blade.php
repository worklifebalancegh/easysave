
@extends('layouts.admin')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">
                External Finance
            </h1>

            <p class="mt-1 text-sm text-gray-500">
                Manage external financial evidence and reconciliation.
            </p>
        </div>

        @can('finance.statements.import')
            <a href="{{ route('admin.finance.external.statements.create') }}"
               class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">
                Import Statement
            </a>
        @endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">

        @foreach([
            'active_accounts' => 'Active Accounts',
            'pending_accounts' => 'Pending Accounts',
            'pending_statements' => 'Pending Statements',
            'pending_matches' => 'Pending Matches',
            'unmatched_transactions' => 'Unmatched Transactions',
        ] as $key => $label)

            <div class="rounded-xl border bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">
                    {{ $label }}
                </p>

                <p class="mt-3 text-3xl font-bold text-gray-900">
                    {{ number_format($metrics[$key]) }}
                </p>
            </div>

        @endforeach

    </div>

    <div class="overflow-hidden rounded-xl border bg-white">

        <div class="flex items-center justify-between border-b p-5">
            <h2 class="font-semibold">
                External Financial Accounts
            </h2>

            @can('finance.external-accounts.view')
                <a href="{{ route('admin.finance.external.accounts.index') }}"
                   class="text-sm font-medium text-emerald-700">
                    Manage Accounts
                </a>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-gray-500">
                    <tr>
                        <th class="p-4">Account</th>
                        <th class="p-4">Provider</th>
                        <th class="p-4">GL Account</th>
                        <th class="p-4">Identifier</th>
                        <th class="p-4">Status</th>
                    </tr>
                </thead>

                <tbody class="divide-y">
                    @forelse($accounts as $account)
                        <tr>
                            <td class="p-4 font-medium">
                                {{ $account->account_name }}
                            </td>

                            <td class="p-4">
                                {{ $account->provider }}
                            </td>

                            <td class="p-4">
                                {{ $account->ledgerAccount->code }}
                            </td>

                            <td class="p-4">
                                {{ $account->account_identifier_masked }}
                            </td>

                            <td class="p-4">
                                {{ ucfirst($account->status) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5"
                                class="p-8 text-center text-gray-500">
                                No external accounts registered.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t p-4">
            {{ $accounts->links() }}
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border bg-white">
        <h2 class="border-b p-5 font-semibold">
            Recent Reconciliation Runs
        </h2>

        <div class="divide-y">
            @forelse($recentRuns as $run)

                <a href="{{ route(
                    'admin.finance.external.reconciliation.show',
                    $run
                ) }}"
                   class="flex flex-wrap items-center justify-between gap-4 p-5 hover:bg-gray-50">

                    <div>
                        <p class="font-medium">
                            {{ $run->statement->account->account_name }}
                        </p>

                        <p class="text-xs text-gray-500">
                            {{ $run->completed_at->format('d M Y H:i') }}
                        </p>
                    </div>

                    <div class="text-right">
                        <p class="font-semibold">
                            GHS {{ $run->closing_difference }}
                        </p>

                        <p class="text-xs {{ $run->status === 'reconciled'
                            ? 'text-emerald-700'
                            : 'text-red-600' }}">
                            {{ ucfirst($run->status) }}
                        </p>
                    </div>
                </a>

            @empty
                <p class="p-8 text-center text-sm text-gray-500">
                    No reconciliation runs available.
                </p>
            @endforelse
        </div>
    </div>

</div>
@endsection
