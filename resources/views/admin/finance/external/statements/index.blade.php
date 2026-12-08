
@extends('layouts.admin')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>
            <h1 class="text-2xl font-bold">
                Financial Statements
            </h1>

            <p class="mt-1 text-sm text-gray-500">
                Official bank and Mobile Money statement records.
            </p>
        </div>

        @can('finance.statements.import')
            <a href="{{ route('admin.finance.external.statements.create') }}"
               class="rounded-lg bg-emerald-700 px-4 py-2 text-white">

                Import Statement

            </a>
        @endcan

    </div>

    <form method="GET"
          class="grid gap-4 rounded-xl border bg-white p-4 md:grid-cols-3">

        <div>
            <label class="mb-1 block text-sm">Financial Account</label>

            <select name="account_id"
                    class="w-full rounded-lg border-gray-300">

                <option value="">All accounts</option>

                @foreach($accounts as $account)
                    <option value="{{ $account->id }}"
                        @selected(request('account_id') == $account->id)>
                        {{ $account->account_name }}
                    </option>
                @endforeach

            </select>
        </div>

        <div>
            <label class="mb-1 block text-sm">Statement Status</label>

            <select name="status"
                    class="w-full rounded-lg border-gray-300">

                <option value="">All statuses</option>

                @foreach([
                    'pending_verification' => 'Pending Verification',
                    'verified' => 'Verified',
                    'rejected' => 'Rejected',
                ] as $value => $label)

                    <option value="{{ $value }}"
                        @selected(request('status') === $value)>
                        {{ $label }}
                    </option>

                @endforeach

            </select>
        </div>

        <div class="flex items-end gap-2">
            <button class="rounded-lg bg-gray-900 px-5 py-2 text-white">
                Filter
            </button>

            <a href="{{ route('admin.finance.external.statements.index') }}"
               class="rounded-lg border px-5 py-2">
                Reset
            </a>
        </div>

    </form>

    <div class="overflow-hidden rounded-xl border bg-white">

        <div class="overflow-x-auto">

            <table class="w-full text-left text-sm">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="p-4">Statement</th>
                        <th class="p-4">Account</th>
                        <th class="p-4">Period</th>
                        <th class="p-4">Opening Balance</th>
                        <th class="p-4">Closing Balance</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y">

                    @forelse($statements as $statement)

                        <tr>

                            <td class="p-4">
                                <p class="font-medium">
                                    {{ $statement->statement_reference }}
                                </p>

                                <p class="text-xs text-gray-500">
                                    {{ $statement->importer?->name }}
                                </p>
                            </td>

                            <td class="p-4">
                                {{ $statement->account->account_name }}
                            </td>

                            <td class="whitespace-nowrap p-4">
                                {{ $statement->period_start_at->format('d M Y') }}

                                <span class="block text-xs text-gray-500">
                                    to {{ $statement->period_end_at
                                        ->copy()
                                        ->subSecond()
                                        ->format('d M Y') }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap p-4">
                                GHS {{ $statement->opening_balance }}
                            </td>

                            <td class="whitespace-nowrap p-4 font-semibold">
                                GHS {{ $statement->closing_balance }}
                            </td>

                            <td class="p-4">
                                {{ ucfirst(str_replace(
                                    '_',
                                    ' ',
                                    $statement->status->value
                                )) }}
                            </td>

                            <td class="p-4">

                                <a href="{{ route(
                                    'admin.finance.external.statements.show',
                                    $statement
                                ) }}"
                                   class="font-medium text-emerald-700">

                                    View

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="7"
                                class="p-10 text-center text-gray-500">
                                No statements found.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t p-4">
            {{ $statements->links() }}
        </div>

    </div>

</div>
@endsection
