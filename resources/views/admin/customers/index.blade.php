
@extends('layouts.admin')

@section('title', 'Customers')
@section('page_heading', 'Customer Management')

@section('content')

<div class="space-y-6">

    <div>
        <h2 class="text-2xl font-bold">Customer Directory</h2>
        <p class="mt-1 text-sm text-slate-500">
            Manage registered EasySaveGH customers.
        </p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">

        @foreach([
            'Total Customers' => 'total',
            'Approved Accounts' => 'approved',
            'Pending Approval' => 'pending',
            'KYC Verified' => 'verified',
            'Suspended Accounts' => 'suspended',
            'Disabled Login' => 'disabled',
        ] as $label => $key)

            <div class="rounded-2xl border bg-white p-5">
                <p class="text-xs text-slate-500">
                    {{ $label }}
                </p>
                <p class="mt-2 text-2xl font-bold">
                    {{ number_format($summary[$key]) }}
                </p>
            </div>

        @endforeach

    </div>

    <form method="GET"
          action="{{ route('admin.customers.index') }}"
          class="rounded-2xl border bg-white p-5">

        <div class="grid gap-4 md:grid-cols-3">

            <div>
                <label for="customer-search" class="mb-1 block text-xs font-semibold">
                    Search Customer
                </label>
                <input id="customer-search" type="search" maxlength="150"
                       name="search"
                       value="{{ request('search') }}"
                       placeholder="{{ auth()->user()->can('savings-challenges.view') ? 'Name, email, phone, ID or challenge code' : 'Name, email, phone or ID' }}"
                       class="w-full rounded-xl border-slate-300">
            </div>

            @foreach([
                'status' => [
                    'label' => 'Account Status',
                    'options' => [
                        'pending', 'approved',
                        'rejected', 'suspended',
                    ],
                ],
                'kyc' => [
                    'label' => 'KYC Status',
                    'options' => [
                        'unverified', 'pending',
                        'verified', 'rejected',
                    ],
                ],
                'access' => [
                    'label' => 'Login Access',
                    'options' => ['enabled', 'disabled'],
                ],
                'email_status' => [
                    'label' => 'Email Verification',
                    'options' => ['verified', 'unverified'],
                ],
            ] as $field => $filter)

                <div>
                    <label class="mb-1 block text-xs font-semibold">
                        {{ $filter['label'] }}
                    </label>

                    <select name="{{ $field }}"
                            class="w-full rounded-xl border-slate-300">

                        <option value="">All</option>

                        @foreach($filter['options'] as $option)
                            <option value="{{ $option }}"
                                @selected(request($field) === $option)>
                                {{ ucfirst($option) }}
                            </option>
                        @endforeach

                    </select>
                </div>

            @endforeach

            <div>
                <label class="mb-1 block text-xs font-semibold">
                    Registered From
                </label>
                <input type="date"
                       name="registered_from"
                       value="{{ request('registered_from') }}"
                       class="w-full rounded-xl border-slate-300">
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold">
                    Registered To
                </label>
                <input type="date"
                       name="registered_to"
                       value="{{ request('registered_to') }}"
                       class="w-full rounded-xl border-slate-300">
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold">
                    Sort By
                </label>

                <select name="sort"
                        class="w-full rounded-xl border-slate-300">

                    @foreach([
                        'newest' => 'Newest First',
                        'oldest' => 'Oldest First',
                        'name' => 'Customer Name',
                    ] as $value => $label)

                        <option value="{{ $value }}"
                            @selected(request('sort', 'newest') === $value)>
                            {{ $label }}
                        </option>

                    @endforeach

                </select>
            </div>

        </div>

        <div class="mt-5 flex gap-3">

            <button class="rounded-xl bg-emerald-700
                           px-5 py-3 text-sm font-semibold text-white">
                Apply Filters
            </button>

            <a href="{{ route('admin.customers.index') }}"
               class="rounded-xl border px-5 py-3 text-sm">
                Reset
            </a>

        </div>

        @if($errors->any())
            <div class="mt-4 text-sm text-red-700">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

    </form>

    <section class="overflow-hidden rounded-2xl border bg-white">

        <div class="flex flex-wrap items-center gap-3 border-b p-4">
            <span class="text-xs font-semibold text-slate-500">Quick filters</span>
            <a href="{{ route('admin.customers.index', ['status' => 'pending']) }}" class="rounded-lg border px-3 py-2 text-xs font-semibold">Pending approval</a>
            <a href="{{ route('admin.customers.index', ['kyc' => 'pending']) }}" class="rounded-lg border px-3 py-2 text-xs font-semibold">KYC pending</a>
            <a href="{{ route('admin.customers.index', ['status' => 'suspended']) }}" class="rounded-lg border px-3 py-2 text-xs font-semibold">Suspended</a>
            <a href="{{ route('admin.customers.index', ['access' => 'disabled']) }}" class="rounded-lg border px-3 py-2 text-xs font-semibold">Disabled login</a>
        </div>
        <div class="border-b p-5 text-sm text-slate-500">
            {{ number_format($customers->total()) }}
            matching customers
        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full text-left text-sm">

                <thead class="bg-slate-50 text-xs text-slate-500">
                    <tr>
                        <th class="p-4">Customer</th>
                        <th class="p-4">Account</th>
                        <th class="p-4">KYC</th>
                        <th class="p-4">Login Access</th>
                        <th class="p-4">Registered</th>
                        <th class="p-4">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y">

                    @forelse($customers as $customer)

                        <tr>

                            <td class="p-4">
                                <p class="font-semibold">
                                    {{ $customer->name }}
                                </p>
                                <p class="text-xs text-slate-500">
                                    #{{ str_pad(
                                        $customer->id,
                                        6,
                                        '0',
                                        STR_PAD_LEFT
                                    ) }}
                                </p>
                                <p class="text-xs text-slate-500">
                                    {{ $customer->email }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">{{ $customer->phone ?? 'No phone' }} · {{ $customer->email_verified_at ? 'Email verified' : 'Email unverified' }}</p>
                            </td>

                            <td class="p-4">
                                <span class="rounded-full px-3 py-1 text-xs font-semibold capitalize {{ match($customer->account_status) {
                                    'approved' => 'bg-emerald-50 text-emerald-700',
                                    'pending' => 'bg-amber-50 text-amber-700',
                                    'rejected', 'suspended' => 'bg-red-50 text-red-700',
                                    default => 'bg-slate-100 text-slate-600',
                                } }}">{{ $customer->account_status }}</span>
                            </td>

                            <td class="p-4 capitalize">
                                {{ $customer->customerProfile?->kyc_status
                                    ?? 'unverified' }}
                            </td>

                            <td class="p-4">
                                <span class="{{ $customer->is_active
                                    ? 'text-emerald-700'
                                    : 'text-red-700' }}">

                                    {{ $customer->is_active
                                        ? 'Enabled'
                                        : 'Disabled' }}

                                </span>
                            </td>

                            <td class="whitespace-nowrap p-4">
                                {{ $customer->created_at->format('d M Y') }}
                            </td>

                            <td class="p-4">
                                <a href="{{ route(
                                    'admin.customers.show',
                                    $customer
                                ) }}"
                                   class="font-semibold text-emerald-700">
                                    View Customer
                                </a>
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="6"
                                class="p-10 text-center text-slate-500">
                                No matching customers found.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t p-5">
            {{ $customers->links() }}
        </div>

    </section>

</div>

@endsection
