
@extends('layouts.customer')

@section('title', 'Dashboard')
@section('page_heading', 'Dashboard')

@section('meta_description', 'Your EasySaveGH savings dashboard.')

@section('dashboard-content')

<div class="space-y-8">

    {{-- Welcome banner --}}
    <section class="relative overflow-hidden rounded-2xl bg-emerald-700 px-6 py-8 text-white sm:px-8">

        <div class="relative z-10 max-w-2xl">

            <p class="text-sm font-medium text-emerald-100">
                YOUR FINANCIAL JOURNEY STARTS HERE
            </p>

            <h2 class="mt-3 text-2xl font-bold sm:text-3xl">
                Welcome back, {{ $user->name }}!
            </h2>

            <p class="mt-3 max-w-xl text-sm leading-6 text-emerald-50 sm:text-base">
                Every contribution brings you closer to your financial goals.
                Stay consistent, keep saving and make your plans a reality.
            </p>

            <a
                href="{{ url('/savings-challenges') }}"
                class="mt-6 inline-flex items-center rounded-xl bg-white px-5 py-3 text-sm font-bold text-emerald-700 transition hover:bg-emerald-50"
            >
                Explore Savings Challenges
                <span class="ml-2">→</span>
            </a>

        </div>

        <div class="pointer-events-none absolute -right-10 -top-16 h-64 w-64 rounded-full border-[35px] border-white/10"></div>
        <div class="pointer-events-none absolute -bottom-32 right-40 h-64 w-64 rounded-full border-[35px] border-white/10"></div>

    </section>

    {{-- Account status --}}
    <section class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-white p-5 sm:flex-row sm:items-center sm:justify-between">

        <div class="flex items-start gap-4">

            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6">
                    <path d="M12 3 4 6v5c0 5 3.5 8 8 10 4.5-2 8-5 8-10V6z"/>
                    <path d="m9 12 2 2 4-4"/>
                </svg>
            </div>

            <div>
                <h3 class="font-semibold text-gray-900">
                    Customer profile completed
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    Your basic account profile has been successfully created.
                </p>
            </div>

        </div>

        <a
            href="{{ url('/profile') }}"
            class="text-sm font-semibold text-emerald-700 hover:text-emerald-800"
        >
            View Profile →
        </a>

    </section>


<div class="grid gap-4 sm:grid-cols-2">

    <div class="rounded-2xl border border-gray-200 bg-white p-5">
        <p class="text-sm text-gray-500">Account Approval</p>

        <p class="mt-2 text-lg font-bold capitalize">
            {{ $user->account_status }}
        </p>

        @if($user->account_status === 'pending')
            <p class="mt-2 text-xs text-amber-700">
                Your account is awaiting administrative approval.
            </p>
        @endif
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white p-5">
        <p class="text-sm text-gray-500">Identity Verification</p>

        <p class="mt-2 text-lg font-bold capitalize">
            {{ $profile->kyc_status }}
        </p>

        @if($profile->kyc_status !== 'verified')
            <a
                href="{{ route('customer.kyc.show') }}"
                class="mt-3 inline-block text-sm font-semibold text-emerald-700"
            >
                Manage Verification →
            </a>
        @endif
    </div>

</div>


    {{-- Statistics --}}
    <section>

        <div class="mb-5">
            <h2 class="text-lg font-bold text-gray-900">
                Savings Overview
            </h2>

            <p class="mt-1 text-sm text-gray-500">
                A summary of your savings activity.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">

            {{-- Active challenges --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-gray-500">Active Challenges</p>

                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                        🎯
                    </div>
                </div>

                <h3 class="mt-5 text-3xl font-bold text-gray-900">0</h3>

                <p class="mt-2 text-xs text-gray-400">
                    Ongoing savings plans
                </p>

            </div>

            {{-- Total savings --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-gray-500">Total Savings</p>

                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                        💰
                    </div>
                </div>

                <h3 class="mt-5 text-3xl font-bold text-gray-900">
                    GHS 0.00
                </h3>

                <p class="mt-2 text-xs text-gray-400">
                    Confirmed contributions
                </p>

            </div>

            {{-- Contributions --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-gray-500">Contributions</p>

                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-purple-50 text-purple-700">
                        📈
                    </div>
                </div>

                <h3 class="mt-5 text-3xl font-bold text-gray-900">0</h3>

                <p class="mt-2 text-xs text-gray-400">
                    Successful contributions
                </p>

            </div>

            {{-- Upcoming payments --}}
            <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-gray-500">Upcoming Payments</p>

                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-50 text-amber-700">
                        📅
                    </div>
                </div>

                <h3 class="mt-5 text-3xl font-bold text-gray-900">0</h3>

                <p class="mt-2 text-xs text-gray-400">
                    Scheduled contributions
                </p>

            </div>

        </div>

    </section>

    {{-- Quick actions --}}
    <section>

        <div class="mb-5">
            <h2 class="text-lg font-bold text-gray-900">
                Quick Actions
            </h2>

            <p class="mt-1 text-sm text-gray-500">
                Access your most important savings activities.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">

            <a
                href="{{ url('/savings-challenges') }}"
                class="group rounded-2xl border border-gray-200 bg-white p-6 transition hover:-translate-y-1 hover:border-emerald-300 hover:shadow-md"
            >

                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-50 text-2xl">
                    +
                </div>

                <h3 class="mt-5 font-bold text-gray-900">
                    Start a Savings Challenge
                </h3>

                <p class="mt-2 text-sm leading-6 text-gray-500">
                    Choose from available savings options and create a new challenge.
                </p>

                <p class="mt-5 text-sm font-semibold text-emerald-700">
                    Explore savings plans →
                </p>

            </a>

            <a
                href="{{ url('/my-savings') }}"
                class="group rounded-2xl border border-gray-200 bg-white p-6 transition hover:-translate-y-1 hover:border-emerald-300 hover:shadow-md"
            >

                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50 text-2xl">
                    💳
                </div>

                <h3 class="mt-5 font-bold text-gray-900">
                    Manage My Savings
                </h3>

                <p class="mt-2 text-sm leading-6 text-gray-500">
                    View your active challenges, contribution progress and savings targets.
                </p>

                <p class="mt-5 text-sm font-semibold text-emerald-700">
                    View my savings →
                </p>

            </a>

            <a
                href="{{ url('/group-savings') }}"
                class="group rounded-2xl border border-gray-200 bg-white p-6 transition hover:-translate-y-1 hover:border-emerald-300 hover:shadow-md"
            >

                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-purple-50 text-2xl">
                    👥
                </div>

                <h3 class="mt-5 font-bold text-gray-900">
                    Group Savings
                </h3>

                <p class="mt-2 text-sm leading-6 text-gray-500">
                    Participate in collective savings with friends, family or groups.
                </p>

                <p class="mt-5 text-sm font-semibold text-emerald-700">
                    Explore group savings →
                </p>

            </a>

        </div>

    </section>

    {{-- Recent activity --}}
    <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">

        <div class="flex flex-col gap-2 border-b border-gray-100 p-6 sm:flex-row sm:items-center sm:justify-between">

            <div>
                <h2 class="font-bold text-gray-900">
                    Recent Activity
                </h2>

                <p class="mt-1 text-sm text-gray-500">
                    Keep track of your latest account activities.
                </p>
            </div>

            <a
                href="{{ url('/contributions') }}"
                class="text-sm font-semibold text-emerald-700 hover:text-emerald-800"
            >
                View History →
            </a>

        </div>

        <div class="px-6 py-14 text-center">

            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-gray-50 text-3xl">
                📊
            </div>

            <h3 class="mt-4 font-semibold text-gray-900">
                No activity yet
            </h3>

            <p class="mx-auto mt-2 max-w-sm text-sm leading-6 text-gray-500">
                Your contributions, payments and savings activities will appear here once you start using EasySaveGH.
            </p>

            <a
                href="{{ url('/savings-challenges') }}"
                class="mt-5 inline-flex items-center rounded-xl bg-emerald-600 px-5 py-3 text-sm font-semibold text-white hover:bg-emerald-700"
            >
                Start Saving
            </a>

        </div>

    </section>

</div>

@endsection
