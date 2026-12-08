
@extends('layouts.admin')

@section('title', 'Customers')
@section('page_heading', 'Customer Management')

@section('content')

<div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h2 class="text-2xl font-bold">All Customers</h2>
        <p class="mt-1 text-sm text-slate-500">
            Manage registered customers and review their account status.
        </p>
    </div>
</div>

<form method="GET" action="{{ route('admin.customers.index') }}"
      class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 md:grid-cols-4">

    <input
        type="search"
        name="search"
        value="{{ request('search') }}"
        placeholder="Search name or email"
        class="rounded-xl border border-slate-300 px-4 py-3 text-sm"
    >

    <select name="status" class="rounded-xl border border-slate-300 px-4 py-3 text-sm">
        <option value="">All account statuses</option>
        @foreach(['pending', 'approved', 'rejected', 'suspended'] as $status)
            <option value="{{ $status }}" @selected(request('status') === $status)>
                {{ ucfirst($status) }}
            </option>
        @endforeach
    </select>

    <select name="kyc" class="rounded-xl border border-slate-300 px-4 py-3 text-sm">
        <option value="">All KYC statuses</option>
        @foreach(['unverified', 'pending', 'verified', 'rejected'] as $status)
            <option value="{{ $status }}" @selected(request('kyc') === $status)>
                {{ ucfirst($status) }}
            </option>
        @endforeach
    </select>

    <button type="submit"
            class="rounded-xl bg-emerald-600 px-5 py-3 text-sm font-semibold text-white hover:bg-emerald-700">
        Filter Customers
    </button>

</form>

<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">

    <div class="overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-4">Customer</th>
                    <th class="px-5 py-4">Account Status</th>
                    <th class="px-5 py-4">KYC Status</th>
                    <th class="px-5 py-4">Registration</th>
                    <th class="px-5 py-4">Action</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-slate-100">
                @forelse($customers as $customer)
                    <tr>
                        <td class="px-5 py-4">
                            <p class="font-semibold">{{ $customer->name }}</p>
                            <p class="text-xs text-slate-500">{{ $customer->email }}</p>
                        </td>

                        <td class="px-5 py-4 capitalize">
                            {{ $customer->account_status }}
                        </td>

                        <td class="px-5 py-4 capitalize">
                            {{ $customer->customerProfile?->kyc_status ?? 'Unverified' }}
                        </td>

                        <td class="px-5 py-4">
                            {{ $customer->created_at->format('d M Y') }}
                        </td>

                        <td class="px-5 py-4">
                            <a href="{{ route('admin.customers.show', $customer) }}"
                               class="font-semibold text-emerald-700">
                                Review
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-5 py-10 text-center text-slate-500">
                            No customers found.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

</div>

<div>
    {{ $customers->links() }}
</div>

@endsection
