
@extends('layouts.admin')

@section('title', 'Admin Dashboard')
@section('page_heading', 'Dashboard Overview')

@section('content')

<div>
    <h2 class="text-2xl font-bold text-slate-900">
        Welcome back, {{ auth()->user()->name }}
    </h2>

    <p class="mt-1 text-sm text-slate-500">
        Monitor customer registrations, account approvals and KYC verification.
    </p>
</div>

{{-- Customer statistics --}}
<div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">

    @foreach([
        [
            'label' => 'Total Customers',
            'value' => $stats['total_customers'],
            'color' => 'text-slate-900',
        ],
        [
            'label' => 'Pending Accounts',
            'value' => $stats['pending_accounts'],
            'color' => 'text-amber-600',
        ],
        [
            'label' => 'Approved Accounts',
            'value' => $stats['approved_accounts'],
            'color' => 'text-emerald-600',
        ],
        [
            'label' => 'Pending KYC',
            'value' => $stats['pending_kyc'],
            'color' => 'text-blue-600',
        ],
    ] as $stat)

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <p class="text-sm font-medium text-slate-500">
                {{ $stat['label'] }}
            </p>

            <h3 class="mt-4 text-3xl font-bold {{ $stat['color'] }}">
                {{ number_format($stat['value']) }}
            </h3>
        </div>

    @endforeach

</div>

{{-- Operations --}}
<div class="grid grid-cols-1 gap-5 md:grid-cols-2">

    <a
        href="{{ route('admin.customers.index', ['status' => 'pending']) }}"
        class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm hover:border-emerald-300"
    >
        <div class="flex items-center justify-between">
            <h3 class="font-bold text-slate-900">Account Approvals</h3>
            <span class="text-2xl">◷</span>
        </div>

        <p class="mt-3 text-sm text-slate-500">
            Review newly registered customers and approve eligible accounts.
        </p>

        <p class="mt-5 text-sm font-semibold text-emerald-700">
            Review {{ $stats['pending_accounts'] }} pending accounts →
        </p>
    </a>

    <a
        href="{{ route('admin.customers.index', ['kyc' => 'pending']) }}"
        class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm hover:border-emerald-300"
    >
        <div class="flex items-center justify-between">
            <h3 class="font-bold text-slate-900">KYC Verification</h3>
            <span class="text-2xl">✓</span>
        </div>

        <p class="mt-3 text-sm text-slate-500">
            Review customer identity verification submissions.
        </p>

        <p class="mt-5 text-sm font-semibold text-emerald-700">
            Review {{ $stats['pending_kyc'] }} pending requests →
        </p>
    </a>

</div>

{{-- Recent customers --}}
<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

    <div class="flex items-center justify-between border-b border-slate-100 p-6">
        <div>
            <h3 class="font-bold text-slate-900">Recent Customers</h3>
            <p class="mt-1 text-sm text-slate-500">
                Latest customer registrations
            </p>
        </div>

        <a
            href="{{ route('admin.customers.index') }}"
            class="text-sm font-semibold text-emerald-700"
        >
            View All →
        </a>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-6 py-4">Customer</th>
                    <th class="px-6 py-4">Account</th>
                    <th class="px-6 py-4">KYC</th>
                    <th class="px-6 py-4">Registered</th>
                    <th class="px-6 py-4">Action</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-slate-100">

                @forelse($recentCustomers as $customer)
                    <tr>
                        <td class="px-6 py-4">
                            <p class="font-semibold text-slate-900">
                                {{ $customer->name }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ $customer->email }}
                            </p>
                        </td>

                        <td class="px-6 py-4 capitalize">
                            {{ $customer->account_status }}
                        </td>

                        <td class="px-6 py-4 capitalize">
                            {{ $customer->customerProfile?->kyc_status ?? 'Unverified' }}
                        </td>

                        <td class="px-6 py-4">
                            {{ $customer->created_at->format('d M Y') }}
                        </td>

                        <td class="px-6 py-4">
                            <a
                                href="{{ route('admin.customers.show', $customer) }}"
                                class="font-semibold text-emerald-700"
                            >
                                Review
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-10 text-center text-slate-500">
                            No customer registrations found.
                        </td>
                    </tr>
                @endforelse

            </tbody>
        </table>
    </div>

</section>

@endsection
