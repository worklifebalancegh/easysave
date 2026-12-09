@extends('layouts.admin')

@section('title', 'Customer Payout Accounts')
@section('page_heading', 'Customer Payout Accounts')

@section('content')

<div class="space-y-6">

    @if(session('success'))

        <div class="rounded-xl bg-emerald-50 p-4
                    text-sm text-emerald-700">

            {{ session('success') }}

        </div>

    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">

        @foreach($summary as $label => $count)

            <a href="{{ route(
                    'admin.payout-accounts.index',
                    ['status' => $label]
                ) }}"
               class="rounded-2xl border bg-white p-5">

                <p class="text-sm capitalize text-slate-500">

                    {{ $label }}

                </p>

                <p class="mt-2 text-3xl font-bold">

                    {{ $count }}

                </p>

            </a>

        @endforeach

    </div>

    <form method="GET"
          action="{{ route('admin.payout-accounts.index') }}"
          class="grid gap-3 rounded-2xl border
                 bg-white p-5 md:grid-cols-4">

        @if(request('customer_id'))

            <input type="hidden"
                   name="customer_id"
                   value="{{ request('customer_id') }}">

        @endif

        <input type="search"
               name="search"
               value="{{ request('search') }}"
               placeholder="Customer name, email or reference"
               class="rounded-xl border-slate-300">

        <select name="status"
                class="rounded-xl border-slate-300">

            @foreach([
                'pending',
                'verified',
                'rejected',
                'deactivated',
            ] as $value)

                <option value="{{ $value }}"
                    @selected($status === $value)>

                    {{ ucfirst($value) }}

                </option>

            @endforeach

        </select>

        <select name="account_type"
                class="rounded-xl border-slate-300">

            <option value="">All Account Types</option>

            <option value="mobile_money"
                @selected(request('account_type')
                    === 'mobile_money')>

                Mobile Money

            </option>

            <option value="bank"
                @selected(request('account_type') === 'bank')>

                Bank Account

            </option>

        </select>

        <button class="rounded-xl bg-slate-900
                       px-4 py-3 text-sm
                       font-semibold text-white">

            Apply Filters

        </button>

    </form>

    <section class="overflow-hidden rounded-2xl
                    border bg-white">

        <div class="overflow-x-auto">

            <table class="w-full text-left text-sm">

                <thead class="bg-slate-50 text-slate-600">

                    <tr>

                        <th class="p-4">Customer</th>

                        <th class="p-4">Provider</th>

                        <th class="p-4">Account</th>

                        <th class="p-4">Status</th>

                        <th class="p-4">Registered</th>

                        <th class="p-4">Action</th>

                    </tr>

                </thead>

                <tbody class="divide-y">

                    @forelse($accounts as $account)

                        <tr>

                            <td class="p-4">

                                <p class="font-semibold">
                                    {{ $account->user->name }}
                                </p>

                                <p class="text-xs text-slate-500">
                                    {{ $account->user->email }}
                                </p>

                            </td>

                            <td class="p-4">

                                {{ $account->provider_name }}

                            </td>

                            <td class="p-4">

                                {{ $account->masked_identifier }}

                                @if($account->is_default)

                                    <p class="text-xs
                                              text-emerald-700">

                                        Default

                                    </p>

                                @endif

                            </td>

                            <td class="p-4">

                                {{ $account->status->label() }}

                            </td>

                            <td class="p-4">

                                {{ $account->created_at
                                    ->format('d M Y') }}

                            </td>

                            <td class="p-4">

                                @can('customer-payout-accounts.verify')

                                    <a href="{{ route(
                                            'admin.payout-accounts.show',
                                            $account
                                        ) }}"
                                       class="font-semibold
                                              text-emerald-700">

                                        {{ $account->status
                                            ->canBeReviewed()
                                                ? 'Review'
                                                : 'View' }}

                                    </a>

                                @endcan

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="6"
                                class="p-10 text-center
                                       text-slate-500">

                                No payout accounts found.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t p-4">

            {{ $accounts->links() }}

        </div>

    </section>

</div>

@endsection
