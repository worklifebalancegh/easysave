
@extends('layouts.admin')

@section('title', 'Customer Profile')
@section('page_heading', 'Customer 360')

@section('content')

@php
    $money = static function ($amount): string {

        [$whole, $fraction] = explode(
            '.',
            bcadd((string) $amount, '0', 2)
        );

        return preg_replace(
            '/\B(?=(\d{3})+(?!\d))/',
            ',',
            $whole
        ) . '.' . $fraction;
    };
@endphp

<div class="space-y-6">

    <a href="{{ route('admin.customers.index') }}"
       class="text-sm font-semibold text-emerald-700">
        &larr; Back to Customers
    </a>

    @if(session('success'))
        <div class="rounded-xl bg-emerald-50
                    p-4 text-sm text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl bg-red-50
                    p-4 text-sm text-red-800">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    {{-- Customer identity header --}}

    <section class="rounded-2xl bg-emerald-900 p-6 text-white">

        <div class="flex flex-wrap items-start
                    justify-between gap-4">

            <div>

                <p class="text-xs text-emerald-200">

                    Customer #{{ str_pad(
                        $customer->id,
                        6,
                        '0',
                        STR_PAD_LEFT
                    ) }}

                </p>

                <h2 class="mt-2 text-2xl font-bold">
                    {{ $customer->name }}
                </h2>

                <p class="mt-1 text-sm text-emerald-100">
                    {{ $customer->email }}
                </p>

                <p class="mt-2 text-xs text-emerald-200">

                    Member since
                    {{ $customer->created_at->format('d M Y') }}

                </p>

            </div>

            @canany([
                'customers.approve',
                'customers.reject',
                'kyc.review',
                'kyc.documents.view',
            ])

                <a href="{{ route(
                    'admin.customers.review',
                    $customer
                ) }}"
                   class="rounded-xl bg-white px-4 py-3
                          text-sm font-semibold text-emerald-900">

                    Account & Identity Review

                </a>

            @endcanany

        </div>

        <div class="mt-5 flex flex-wrap gap-2">

            <span class="rounded-full bg-white/15
                         px-3 py-1 text-xs capitalize">

                Account: {{ $customer->account_status }}

            </span>

            <span class="rounded-full bg-white/15
                         px-3 py-1 text-xs capitalize">

                KYC: {{ $customer->customerProfile?->kyc_status
                    ?? 'unverified' }}

            </span>

            <span class="rounded-full bg-white/15
                         px-3 py-1 text-xs">

                Login: {{ $customer->is_active
                    ? 'Enabled'
                    : 'Disabled' }}

            </span>

        </div>

        @if($liability !== null)

            <div class="mt-6 border-t border-white/20 pt-6">

                <p class="text-sm text-emerald-200">
                    Customer Savings Liability
                </p>

                <h3 class="mt-2 text-3xl font-bold">
                    GHS {{ $money($liability) }}
                </h3>

                <p class="mt-2 text-xs text-emerald-200">
                    Recorded customer liability excluding reserved payouts; not a withdrawable balance.
                </p>

            </div>

        @endif

    </section>

    {{-- Permission-aware navigation --}}

    <nav aria-label="Customer profile sections" class="flex flex-wrap gap-2
                rounded-2xl border bg-white p-3">

        @foreach($tabs as $key => $label)

            <a href="{{ route('admin.customers.show', [
                'customer' => $customer,
                'tab' => $key,
            ]) }}"
               @if($tab === $key) aria-current="page" @endif
               class="rounded-xl px-4 py-3 text-sm font-semibold
                   {{ $tab === $key
                        ? 'bg-emerald-700 text-white'
                        : 'text-slate-600 hover:bg-slate-100' }}">

                {{ $label }}

            </a>

        @endforeach

    </nav>

    {{-- Selected section --}}

    @switch($tab)

        @case('overview')
            @include('admin.customers.partials.overview')
            @break

        @case('savings')
            @include('admin.customers.partials.savings')
            @break

        @case('payments')
            @include('admin.customers.partials.payments')
            @break

        @case('payouts')
            @include('admin.customers.partials.payouts')
            @break

        @case('support')
            @include('admin.customers.partials.support')
            @break

        @case('audit')
            @include('admin.customers.partials.audit')
            @break

        @case('services')
            @include('admin.customers.partials.services')
            @break

            @case('history')
    @include('admin.customers.partials.history')
    @break

    @endswitch

</div>

@endsection
