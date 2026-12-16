
@extends('layouts.customer')

@section('title', 'My Account')
@section('page_heading', 'My Account')

@section('dashboard-content')

<div class="mx-auto max-w-6xl space-y-6">

    {{-- Account Overview --}}

    <section class="rounded-2xl bg-emerald-800
                    p-6 text-white sm:p-8">

        <div class="flex flex-wrap items-center gap-5">

            <div class="flex h-20 w-20 shrink-0
                        items-center justify-center
                        rounded-full bg-white
                        text-3xl font-bold text-emerald-800">

                {{ strtoupper(
                    mb_substr($customer->name, 0, 1)
                ) }}

            </div>

            <div class="min-w-0 flex-1">

                <p class="text-sm text-emerald-200">

                    Your EasySaveGH Account

                </p>

                <h2 class="mt-1 text-2xl font-bold">

                    {{ $customer->name }}

                </h2>

                <p class="mt-1 break-all text-sm
                          text-emerald-100">

                    {{ $customer->email }}

                </p>

                <div class="mt-3 flex flex-wrap gap-2">

                    <span class="rounded-full
                                 bg-white/15 px-3 py-1
                                 text-xs font-medium">

                        {{ $profile->kyc_status_label }}

                    </span>

                    <span class="rounded-full
                                 bg-white/15 px-3 py-1
                                 text-xs font-medium">

                        Account:
                        {{ ucfirst($customer->account_status) }}

                    </span>

                </div>

            </div>

        </div>

        <div class="mt-6 border-t border-emerald-600
                    pt-4 text-sm text-emerald-100">

            Member since
            {{ $customer->created_at->format('F Y') }}

        </div>

    </section>


    {{-- Verification Reminder --}}

    @if($profile->kyc_status !== 'verified')

        <section class="rounded-2xl border
                        border-amber-200 bg-amber-50 p-5">

            <h3 class="font-bold text-amber-900">

                Complete Your Identity Verification

            </h3>

            <p class="mt-2 text-sm leading-6
                      text-amber-800">

                Identity verification helps us protect
                your account and provide access to
                eligible savings services.

            </p>

            <a href="{{ route('customer.kyc.show') }}"
               class="mt-3 inline-flex rounded-lg
                      bg-amber-700 px-4 py-2.5
                      text-sm font-semibold text-white">

                View Verification Status

            </a>

        </section>

    @endif


    {{-- Account Services --}}

    @php

        $sections = [

            'Personal Account' => [

                [
                    'icon' => '👤',
                    'title' => 'Personal Information',
                    'description' =>
                        'Manage your personal and contact information.',
                    'route' => 'customer.profile.show',
                ],

                [
                    'icon' => '🛡️',
                    'title' => 'Identity Verification',
                    'description' =>
                        'View your KYC status and verification details.',
                    'route' => 'customer.kyc.show',
                ],

                [
                    'icon' => '📝',

                    'title' => 'Profile Corrections',

                    'description' =>
                        'Request changes to your registered '
                        . 'or verified personal information.',

                    'route' => 'customer.corrections.index',
                ],

                [
                    'icon' => '👤',

                    'title' => 'Next of Kin',

                    'description' =>
                        'Register or update your trusted contact.',

                    'route' => 'customer.next-of-kin.edit',
                ],

                [
                    'icon' => '👥',

                    'title' => 'My Beneficiaries',

                    'description' =>
                        'Nominate beneficiaries and manage '
                        . 'your savings allocations.',

                    'route' => 'customer.beneficiaries.index',
                ],

                [
                    'icon' => '💳',

                    'title' => 'Payout Accounts',

                    'description' =>
                        'Manage your Mobile Money and bank accounts '
                        . 'for future savings payouts.',

                    'route' => 'customer.payout-accounts.index',
                ],

            ],

            'Documents & Preferences' => [

                [
                    'icon' => '📄',

                    'title' => 'Documents & Agreements',

                    'description' =>
                        'View and download your savings agreements, '
                        . 'receipts and financial statements.',

                    'route' => 'customer.documents.index',
                ],

                [
                    'icon' => '🔐',

                    'title' => 'Account Security',

                    'description' =>
                        'Manage your password, two-factor '
                        . 'authentication and login sessions.',

                    'route' => 'customer.security.index',
                ],

                [
                    'icon' => '🔔',
                    'title' => 'Notifications',
                    'description' =>
                        'View your account notifications and updates.',
                    'route' => 'customer.notifications.index',
                ],

                [
                    'icon' => '🔔',

                    'title' => 'Communication Preferences',

                    'description' =>
                        'Manage savings reminders, email, SMS, '
                        . 'WhatsApp and promotional communications.',

                    'route' => 'customer.communication.index',
                ],

                [
                    'icon' => '🎧',

                    'title' => 'Help & Support',

                    'description' =>
                        'Get assistance, report issues and track '
                        . 'your support requests.',

                    'route' => 'customer.support.index',
                ],

            ],

        ];

    @endphp

    @foreach($sections as $heading => $items)

        <section>

            <h3 class="mb-4 text-lg font-bold
                       text-slate-900">

                {{ $heading }}

            </h3>

            <div class="grid gap-4 md:grid-cols-2">

                @foreach($items as $item)

                    @php

                        $available =
                            $item['route']
                            && \Illuminate\Support\Facades\Route::has(
                                $item['route']
                            );

                    @endphp

                    <article class="rounded-2xl border
                                    border-slate-200 bg-white
                                    p-5 shadow-sm">

                        <div class="flex items-start gap-4">

                            <div class="flex h-12 w-12
                                        shrink-0 items-center
                                        justify-center rounded-xl
                                        bg-emerald-50 text-xl">

                                {{ $item['icon'] }}

                            </div>

                            <div class="flex-1">

                                <h4 class="font-bold
                                           text-slate-900">

                                    {{ $item['title'] }}

                                </h4>

                                <p class="mt-1 text-sm
                                          leading-6 text-slate-500">

                                    {{ $item['description'] }}

                                </p>

                                @if($available)

                                    <a href="{{ route($item['route']) }}"
                                       class="mt-3 inline-flex
                                              text-sm font-semibold
                                              text-emerald-700">

                                        Manage &rarr;

                                    </a>

                                @else

                                    <span class="mt-3 inline-flex
                                                 rounded-full
                                                 bg-slate-100 px-3 py-1
                                                 text-xs text-slate-500">

                                        Coming Soon

                                    </span>

                                @endif

                            </div>

                        </div>

                    </article>

                @endforeach

            </div>

        </section>

    @endforeach


    {{-- Security Information --}}

    <section class="rounded-2xl border
                    bg-white p-6">

        <h3 class="font-bold text-slate-900">

            Keep Your Account Secure

        </h3>

        <p class="mt-2 text-sm leading-6 text-slate-500">

            Never share your password, verification codes
            or Mobile Money PIN with anyone.

            EasySaveGH will never request your
            Mobile Money PIN.

        </p>

    </section>

</div>

@endsection
