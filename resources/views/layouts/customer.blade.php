
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Dashboard') | EasySaveGH</title>

    <meta name="description" content="@yield('meta_description', 'Manage your savings and financial goals with EasySaveGH.')">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('styles')

    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>

<body class="bg-gray-50 text-gray-800 antialiased">

@php
    $customer = auth()->user();

    $navigation = [
        [
            'label' => 'Overview',
            'url' => '/dashboard',
            'active' => request()->is('dashboard'),
            'icon' => 'grid',
        ],
        [
            'label' => 'Savings Challenges',
            'url' => '/savings-challenges',
            'active' => request()->is('savings-challenges*'),
            'icon' => 'target',
        ],
        [
            'label' => 'Prepared savings plans',
            'url' => route('customer.onboarding.index'),
            'active' => request()->routeIs('customer.onboarding.*'),
            'icon' => 'target',
        ],
        [
            'label' => 'My Savings',
            'url' => '/my-savings',
            'active' => request()->is('my-savings*'),
            'icon' => 'wallet',
        ],
        [
            'label' => 'Contributions',
            'url' => '/contributions',
            'active' => request()->is('contributions*'),
            'icon' => 'arrow-up-right',
        ],
        [
            'label' => 'Payment History',
            'url' => '/payments',
            'active' => request()->is('payments*'),
            'icon' => 'receipt',
        ],
        [
            'label' => 'Group Savings',
            'url' => '/group-savings',
            'active' => request()->is('group-savings*'),
            'icon' => 'users',
        ],
        [
            'label' => 'Payouts',
            'url' => '/account/payouts',
            'active' => request()->is('account/payouts*'),
            'icon' => 'landmark',
        ],
    ];
@endphp

<div
    x-data="{
        sidebarOpen: false,
        accountOpen: false
    }"
    class="min-h-screen"
>

    {{-- Mobile sidebar backdrop --}}
    <div
        x-cloak
        x-show="sidebarOpen"
        x-transition.opacity
        @click="sidebarOpen = false"
        class="fixed inset-0 z-40 bg-gray-900/50 lg:hidden"
    ></div>

    {{-- Sidebar --}}
    <aside
        class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-white border-r border-gray-200 transition-transform duration-300 lg:translate-x-0"
        :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    >

        {{-- Brand --}}
        <div class="flex h-20 items-center justify-between px-6 border-b border-gray-100">

            <a href="{{ url('/dashboard') }}" class="flex items-center gap-3">

                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-600 text-white font-bold text-xl">
                    E
                </div>

                <div>
                    <span class="block text-xl font-bold tracking-tight text-gray-900">
                        EasySave<span class="text-emerald-600">GH</span>
                    </span>

                    <span class="text-xs text-gray-500">
                        Your savings companion
                    </span>
                </div>

            </a>

            <button
                @click="sidebarOpen = false"
                class="lg:hidden text-gray-500 hover:text-gray-800"
                aria-label="Close navigation"
            >
                ✕
            </button>

        </div>

        {{-- Customer information --}}
        <div class="mx-4 mt-5 rounded-xl bg-emerald-50 p-4">

            <div class="flex items-center gap-3">

                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white font-semibold">
                    {{ strtoupper(substr($customer->name ?? 'C', 0, 1)) }}
                </div>

                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-gray-900">
                        {{ $customer->name }}
                    </p>

                    <p class="truncate text-xs text-gray-500">
                        {{ $customer->email }}
                    </p>
                </div>

            </div>

            <div class="mt-3 flex items-center gap-2 text-xs font-medium text-emerald-700">
                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                Customer Account
            </div>

        </div>

        {{-- Main navigation --}}
        <nav class="flex-1 overflow-y-auto px-4 py-6">

            <p class="px-3 mb-3 text-xs font-semibold uppercase tracking-wider text-gray-400">
                Main Menu
            </p>

            <div class="space-y-1">

                @foreach($navigation as $item)

                    <a
                        href="{{ url($item['url']) }}"
                        @if($item['active']) aria-current="page" @endif
                        class="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium transition
                        {{ $item['active']
                            ? 'bg-emerald-50 text-emerald-700'
                            : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900' }}"
                    >

                        <span class="flex h-5 w-5 items-center justify-center">
                            @switch($item['icon'])

                                @case('grid')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                                        <rect x="3" y="3" width="7" height="7" rx="1"/>
                                        <rect x="14" y="3" width="7" height="7" rx="1"/>
                                        <rect x="3" y="14" width="7" height="7" rx="1"/>
                                        <rect x="14" y="14" width="7" height="7" rx="1"/>
                                    </svg>
                                    @break

                                @case('target')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                                        <circle cx="12" cy="12" r="9"/>
                                        <circle cx="12" cy="12" r="5"/>
                                        <circle cx="12" cy="12" r="1"/>
                                    </svg>
                                    @break

                                @case('wallet')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                                        <rect x="3" y="5" width="18" height="15" rx="2"/>
                                        <path d="M3 9h18M16 14h2"/>
                                    </svg>
                                    @break

                                @case('arrow-up-right')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                                        <path d="M7 17 17 7M7 7h10v10"/>
                                    </svg>
                                    @break

                                @case('receipt')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                                        <path d="M5 3h14v18l-3-2-4 2-4-2-3 2z"/>
                                        <path d="M9 8h6M9 12h6M9 16h3"/>
                                    </svg>
                                    @break

                                @case('users')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                                        <path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                        <circle cx="10" cy="7" r="4"/>
                                        <path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
                                    </svg>
                                    @break

                                @case('landmark')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                                        <path d="m3 9 9-6 9 6"/>
                                        <path d="M4 10h16M5 10v9m5-9v9m4-9v9m5-9v9M3 21h18"/>
                                    </svg>
                                    @break

                            @endswitch
                        </span>

                        {{ $item['label'] }}

                        @if($item['active'])
                            <span class="ml-auto h-2 w-2 rounded-full bg-emerald-600"></span>
                        @endif

                    </a>

                @endforeach

            </div>

            <p class="px-3 mb-3 mt-8 text-xs font-semibold uppercase tracking-wider text-gray-400">
                Account
            </p>

            <div class="space-y-1">


              <a href="{{ route('customer.account.index') }}"
                 class="flex items-center gap-3 rounded-xl
                        px-3 py-3 text-sm font-medium
                        {{ request()->routeIs(
                            'customer.account.*',
                            'customer.profile.*'
                        )
                            ? 'bg-emerald-50 text-emerald-700'
                            : 'text-gray-600 hover:bg-gray-50' }}">

                  <svg xmlns="http://www.w3.org/2000/svg"
                       viewBox="0 0 24 24"
                       fill="none"
                       stroke="currentColor"
                       stroke-width="1.8"
                       class="h-5 w-5">

                      <circle cx="12" cy="8" r="4"/>

                      <path d="M4 21v-2a8 8 0 0116 0v2"/>

                  </svg>

                  My Account

              </a>


                <a
                    href="{{ route('customer.notifications.index') }}"
                    class="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium text-gray-600 hover:bg-gray-50"
                >
                    <span>🔔</span>
                    Notifications
                </a>

                <a
                    href="{{ route('customer.kyc.show') }}"
                    class="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium text-gray-600 hover:bg-gray-50"
                >
                    <span>🛡️</span>
                    Identity Verification
                </a>

                <a
                    href="{{ route('customer.support.index') }}"
                    class="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium text-gray-600 hover:bg-gray-50"
                >
                    <span>💬</span>
                    Help & Support
                </a>


                <a href="{{ route('customer.payouts.index') }}"
                   class="flex items-center gap-3 rounded-xl px-4 py-3
                          text-sm font-medium
                          {{ request()->routeIs('customer.payouts.*')
                              ? 'bg-emerald-50 text-emerald-800'
                              : 'text-slate-600 hover:bg-slate-50' }}">

                    <svg xmlns="http://www.w3.org/2000/svg"
                         class="h-5 w-5"
                         fill="none"
                         viewBox="0 0 24 24"
                         stroke="currentColor">

                        <path stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="1.5"
                              d="M3 7h18v13H3zM3 7l14-4v4M16 13h5"/>

                    </svg>

                    My Payouts

                </a>


            </div>

        </nav>

        {{-- Sidebar footer --}}
        <div class="border-t border-gray-100 p-4">

            <div class="rounded-xl bg-gray-50 p-4">

                <p class="text-sm font-semibold text-gray-900">
                    Need assistance?
                </p>

                <p class="mt-1 text-xs leading-5 text-gray-500">
                    Our support team is available to help you.
                </p>

                <a
                    href="https://wa.me/233534129595"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="mt-3 inline-flex text-sm font-semibold text-emerald-600 hover:text-emerald-700"
                >
                    Contact Support →
                </a>

            </div>

            <p class="mt-4 text-center text-xs text-gray-400">
                © {{ date('Y') }} EasySaveGH
            </p>

        </div>

    </aside>

    {{-- Main content area --}}
    <div class="min-h-screen lg:pl-72">

        {{-- Topbar --}}
        <header class="sticky top-0 z-30 flex h-20 items-center justify-between border-b border-gray-200 bg-white/95 px-4 backdrop-blur sm:px-6 lg:px-8">

            <div class="flex items-center gap-4">

                <button
                    @click="sidebarOpen = true"
                    class="rounded-lg p-2 text-gray-600 hover:bg-gray-100 lg:hidden"
                    aria-label="Open navigation"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-6 w-6">
                        <path d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>

                <div>
                    <h1 class="text-lg font-bold text-gray-900">
                        @yield('page_heading', 'Dashboard')
                    </h1>

                    <p class="hidden text-xs text-gray-500 sm:block">
                        Welcome to your EasySaveGH account
                    </p>
                </div>

            </div>

            <div class="flex items-center gap-3">

                {{-- Notifications --}}
                <a
                    href="{{ route('customer.notifications.index') }}"
                    class="relative rounded-xl border border-gray-200 p-2.5 text-gray-600 hover:bg-gray-50"
                    aria-label="Notifications"
                >
                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         class="h-5 w-5">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/>
                        <path d="M10 21h4"/>
                    </svg>

                    @php
                        $unreadCount = auth()->user()
                            ->unreadNotifications()
                            ->count();
                    @endphp

                    @if($unreadCount > 0)
                        <span
                            class="absolute -right-2 -top-2 flex min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-xs font-bold text-white"
                        >
                            {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                        </span>
                    @endif
                </a>


                {{-- Account dropdown --}}
                <div class="relative" @click.outside="accountOpen = false">

                    <button
                        @click="accountOpen = !accountOpen"
                        class="flex items-center gap-2 rounded-xl p-1.5 hover:bg-gray-50"
                    >

                        <div class="flex h-9 w-9 items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-700">
                            {{ strtoupper(substr($customer->name ?? 'C', 0, 1)) }}
                        </div>

                        <div class="hidden text-left sm:block">
                            <p class="text-sm font-semibold text-gray-900">
                                {{ $customer->name }}
                            </p>
                            <p class="text-xs text-gray-500">
                                My Account
                            </p>
                        </div>

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="hidden h-4 w-4 text-gray-400 sm:block">
                            <path d="m6 9 6 6 6-6"/>
                        </svg>

                    </button>

                    <div
                        x-cloak
                        x-show="accountOpen"
                        x-transition
                        class="absolute right-0 mt-3 w-56 rounded-xl border border-gray-200 bg-white py-2 shadow-xl"
                    >

                        <div class="border-b border-gray-100 px-4 py-3">
                            <p class="text-sm font-semibold text-gray-900">
                                {{ $customer->name }}
                            </p>
                            <p class="truncate text-xs text-gray-500">
                                {{ $customer->email }}
                            </p>
                        </div>

                        <a href="{{ route('customer.account.index') }}"
                           class="block px-4 py-2.5 text-sm
                                  text-gray-600 hover:bg-gray-50">

                            My Account

                        </a>

                        <a
                            href="{{ route('customer.kyc.show') }}"
                            class="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-medium text-gray-600 hover:bg-gray-50"
                        >
                            <span>🛡️</span>
                            Identity Verification
                        </a>

                        <a href="{{ url('/support') }}"
                           class="block px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50">
                            Help & Support
                        </a>

                        <div class="my-2 border-t border-gray-100"></div>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <button
                                type="submit"
                                class="w-full px-4 py-2.5 text-left text-sm font-medium text-red-600 hover:bg-red-50"
                            >
                                Sign Out
                            </button>
                        </form>

                    </div>

                </div>

            </div>

        </header>

        {{-- Flash messages --}}
        <div class="px-4 pt-5 sm:px-6 lg:px-8">

            @if(session('success'))
                <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    {{ session('success') }}
                </div>
            @endif

            @if(session('error'))
                <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    {{ session('error') }}
                </div>
            @endif

            @if(session('status'))
                <div class="mb-4 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
                    {{ session('status') }}
                </div>
            @endif

        </div>

        {{-- Page content --}}
        <main class="px-4 pb-10 pt-4 sm:px-6 lg:px-8">

            @yield('dashboard-content')

        </main>

    </div>

</div>

@stack('scripts')

</body>
</html>
