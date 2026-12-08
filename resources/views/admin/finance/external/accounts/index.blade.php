
@extends('layouts.admin')

@section('content')
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>
            <h1 class="text-2xl font-bold">
                External Financial Accounts
            </h1>

            <p class="mt-1 text-sm text-gray-500">
                Manage verified bank accounts and Mobile Money wallets.
            </p>
        </div>

        @can('finance.external-accounts.create')
            <a href="{{ route('admin.finance.external.accounts.create') }}"
               class="rounded-lg bg-emerald-700 px-4 py-2 text-sm text-white">

                Register Account

            </a>
        @endcan

    </div>

    @if(session('success'))
        <div class="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-lg bg-red-50 p-4 text-sm text-red-700">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="GET"
          class="flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">

        <div class="flex-1">
            <label class="mb-1 block text-sm">Search</label>

            <input type="text"
                   name="search"
                   value="{{ request('search') }}"
                   placeholder="Account name or provider"
                   class="w-full rounded-lg border-gray-300">
        </div>

        <div>
            <label class="mb-1 block text-sm">Status</label>

            <select name="status"
                    class="rounded-lg border-gray-300">

                <option value="">All statuses</option>

                @foreach(['pending', 'active', 'suspended', 'closed'] as $status)
                    <option value="{{ $status }}"
                        @selected(request('status') === $status)>
                        {{ ucfirst($status) }}
                    </option>
                @endforeach

            </select>
        </div>

        <button class="rounded-lg bg-gray-900 px-5 py-2 text-sm text-white">
            Filter
        </button>

    </form>

    <div class="overflow-hidden rounded-xl border bg-white">

        <div class="overflow-x-auto">

            <table class="w-full text-left text-sm">

                <thead class="bg-gray-50 text-gray-600">
                    <tr>
                        <th class="p-4">Account</th>
                        <th class="p-4">Provider</th>
                        <th class="p-4">GL Account</th>
                        <th class="p-4">Identifier</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y">

                    @forelse($accounts as $account)

                        @php
                            $statusClass = match($account->status) {
                                'active' => 'bg-emerald-50 text-emerald-700',
                                'pending' => 'bg-amber-50 text-amber-700',
                                'suspended' => 'bg-red-50 text-red-700',
                                default => 'bg-gray-100 text-gray-700',
                            };
                        @endphp

                        <tr>

                            <td class="p-4">
                                <p class="font-semibold">
                                    {{ $account->account_name }}
                                </p>

                                <p class="text-xs text-gray-500">
                                    {{ $account->account_code }}
                                </p>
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
                                <span class="rounded-full px-3 py-1 text-xs
                                             font-medium {{ $statusClass }}">

                                    {{ ucfirst($account->status) }}

                                </span>
                            </td>

                            <td class="p-4">

                                <a href="{{ route(
                                    'admin.finance.external.accounts.show',
                                    $account
                                ) }}"
                                   class="font-medium text-emerald-700">

                                    Manage

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="6"
                                class="p-10 text-center text-gray-500">

                                No financial accounts found.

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
</div>
@endsection
