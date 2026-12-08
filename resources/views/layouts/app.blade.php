
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>
        @hasSection('title')
            @yield('title') | EasySaveGH
        @else
            EasySaveGH | Secure Digital Savings
        @endif
    </title>

    <meta name="description"
        content="@yield('meta_description', 'EasySaveGH helps you build better savings habits through secure and convenient digital savings challenges.')">

    <meta name="theme-color" content="#047857">

    {{-- Favicon --}}
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">

    {{-- Vite: Tailwind CSS and Alpine.js --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Page-specific styles --}}
    @stack('styles')
</head>

<body class="min-h-screen bg-slate-50 font-sans antialiased text-slate-800">

    <div
        x-data="{ mobileMenuOpen: false }"
        class="flex min-h-screen flex-col"
    >

        {{-- ========================================= --}}
        {{-- HEADER / NAVIGATION --}}
        {{-- ========================================= --}}

        <header class="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur">

            <nav class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">

                {{-- BRAND --}}
                <a href="{{ url('/') }}" class="flex items-center gap-2">
                    <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-600 text-white">
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="h-5 w-5"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V6m0 2v8m0 0v2m0-10a7 7 0 100 14 7 7 0 000-14z"
                            />
                        </svg>
                    </div>

                    <span class="text-xl font-extrabold tracking-tight text-slate-900">
                        EasySave<span class="text-emerald-600">GH</span>
                    </span>
                </a>

                {{-- DESKTOP NAVIGATION --}}
                <div class="hidden items-center gap-6 md:flex">

                    @auth
                       @if(auth()->user()->customerProfile)
                        <a
                            href="{{ url('/dashboard') }}"
                            class="text-sm font-medium text-slate-600 transition hover:text-emerald-700"
                        >
                            Dashboard
                        </a>

                        <a
                            href="{{ url('/savings-challenges') }}"
                            class="text-sm font-medium text-slate-600 transition hover:text-emerald-700"
                        >
                            My Savings
                        </a>

                        <a
                            href="{{ url('/profile') }}"
                            class="text-sm font-medium text-slate-600 transition hover:text-emerald-700"
                        >
                            My Profile
                        </a>
                        @else

                        <a href="{{ route('onboarding.profile') }}">
                            Complete Your Profile
                        </a>

                        @endif

                        {{-- USER DROPDOWN --}}
                        <div class="relative" x-data="{ open: false }">

                            <button
                                type="button"
                                @click="open = !open"
                                @click.outside="open = false"
                                @keydown.escape.window="open = false"
                                class="flex items-center gap-2 rounded-full border border-slate-200 py-1.5 pl-1.5 pr-3 transition hover:bg-slate-50"
                            >
                                <div class="flex h-8 w-8 items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-700">
                                    {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                                </div>

                                <span class="max-w-28 truncate text-sm font-medium text-slate-700">
                                    {{ auth()->user()->name }}
                                </span>

                                <svg
                                    xmlns="http://www.w3.org/2000/svg"
                                    class="h-4 w-4 text-slate-400"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/>
                                </svg>
                            </button>

                            <div
                                x-cloak
                                x-show="open"
                                x-transition
                                class="absolute right-0 mt-3 w-52 overflow-hidden rounded-xl border border-slate-200 bg-white py-2 shadow-lg"
                            >
                                <div class="border-b border-slate-100 px-4 py-3">
                                    <p class="truncate text-sm font-semibold text-slate-800">
                                        {{ auth()->user()->name }}
                                    </p>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ auth()->user()->email }}
                                    </p>
                                </div>

                                <a
                                    href="{{ url('/profile') }}"
                                    class="block px-4 py-2.5 text-sm text-slate-600 hover:bg-slate-50"
                                >
                                    Account Settings
                                </a>

                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf

                                    <button
                                        type="submit"
                                        class="w-full px-4 py-2.5 text-left text-sm text-red-600 hover:bg-red-50"
                                    >
                                        Sign Out
                                    </button>
                                </form>
                            </div>

                        </div>

                    @else

                        <a
                            href="{{ route('login') }}"
                            class="text-sm font-medium text-slate-600 hover:text-emerald-700"
                        >
                            Sign In
                        </a>

                        <a
                            href="{{ route('register') }}"
                            class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700"
                        >
                            Get Started
                        </a>

                    @endauth

                </div>

                {{-- MOBILE MENU BUTTON --}}
                <button
                    type="button"
                    @click="mobileMenuOpen = !mobileMenuOpen"
                    class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 md:hidden"
                    aria-label="Toggle navigation"
                    :aria-expanded="mobileMenuOpen.toString()"
                >
                    <svg
                        x-show="!mobileMenuOpen"
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-6 w-6"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>

                    <svg
                        x-cloak
                        x-show="mobileMenuOpen"
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-6 w-6"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                    </svg>
                </button>

            </nav>

            {{-- MOBILE NAVIGATION --}}
            <div
                x-cloak
                x-show="mobileMenuOpen"
                x-transition
                @click.outside="mobileMenuOpen = false"
                class="border-t border-slate-100 bg-white px-4 py-4 md:hidden"
            >

                @auth

                    <div class="mb-4 flex items-center gap-3 border-b border-slate-100 pb-4">
                        <div class="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-100 font-bold text-emerald-700">
                            {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                        </div>

                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-800">
                                {{ auth()->user()->name }}
                            </p>
                            <p class="truncate text-xs text-slate-500">
                                {{ auth()->user()->email }}
                            </p>
                        </div>
                    </div>

                    <div class="space-y-1">

                        <a href="{{ url('/dashboard') }}"
                            class="block rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-emerald-50 hover:text-emerald-700">
                            Dashboard
                        </a>

                        <a href="{{ url('/savings-challenges') }}"
                            class="block rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-emerald-50 hover:text-emerald-700">
                            My Savings
                        </a>

                        <a href="{{ url('/profile') }}"
                            class="block rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-emerald-50 hover:text-emerald-700">
                            My Profile
                        </a>

                        <form method="POST" action="{{ route('logout') }}" class="pt-2">
                            @csrf

                            <button
                                type="submit"
                                class="w-full rounded-lg px-3 py-2.5 text-left text-sm font-medium text-red-600 hover:bg-red-50"
                            >
                                Sign Out
                            </button>
                        </form>

                    </div>

                @else

                    <div class="space-y-2">
                        <a href="{{ route('login') }}"
                            class="block rounded-lg px-3 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                            Sign In
                        </a>

                        <a href="{{ route('register') }}"
                            class="block rounded-xl bg-emerald-600 px-4 py-3 text-center text-sm font-semibold text-white hover:bg-emerald-700">
                            Create Account
                        </a>
                    </div>

                @endauth

            </div>

        </header>


        {{-- ========================================= --}}
        {{-- FLASH NOTIFICATIONS --}}
        {{-- ========================================= --}}

        <div class="mx-auto w-full max-w-7xl px-4 pt-4 sm:px-6 lg:px-8">

            @if (session('success'))
                <div
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    class="mb-4 flex items-start justify-between gap-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4"
                >
                    <div class="flex gap-3">
                        <svg
                            class="h-5 w-5 shrink-0 text-emerald-600"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                        </svg>

                        <p class="text-sm font-medium text-emerald-800">
                            {{ session('success') }}
                        </p>
                    </div>

                    <button @click="show = false" class="text-emerald-700 hover:text-emerald-900" aria-label="Dismiss">
                        &times;
                    </button>
                </div>
            @endif

            @if (session('error'))
                <div
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    class="mb-4 flex items-start justify-between gap-4 rounded-xl border border-red-200 bg-red-50 p-4"
                >
                    <p class="text-sm font-medium text-red-800">
                        {{ session('error') }}
                    </p>

                    <button @click="show = false" class="text-red-700" aria-label="Dismiss">
                        &times;
                    </button>
                </div>
            @endif

            @if (session('status'))
                <div class="mb-4 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
                    {{ session('status') }}
                </div>
            @endif

        </div>


        {{-- ========================================= --}}
        {{-- MAIN PAGE CONTENT --}}
        {{-- ========================================= --}}

        <main class="flex-1">

            @yield('content')

        </main>


        {{-- ========================================= --}}
        {{-- FOOTER --}}
        {{-- ========================================= --}}

        <footer class="mt-auto border-t border-slate-200 bg-white">

            <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">

                <div>
                    <p class="text-sm font-bold text-slate-800">
                        EasySave<span class="text-emerald-600">GH</span>
                    </p>

                    <p class="mt-1 text-xs text-slate-500">
                        Building better savings habits, one contribution at a time.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-4 text-xs text-slate-500">

                    <a href="{{ url('/privacy-policy') }}" class="hover:text-emerald-700">
                        Privacy Policy
                    </a>

                    <a href="{{ url('/terms') }}" class="hover:text-emerald-700">
                        Terms of Service
                    </a>

                    <a href="{{ url('/contact') }}" class="hover:text-emerald-700">
                        Contact Us
                    </a>

                </div>

                <p class="text-xs text-slate-400">
                    &copy; {{ date('Y') }} EasySaveGH. All rights reserved.
                </p>

            </div>

        </footer>

    </div>

    {{-- Page-specific JavaScript --}}
    @stack('scripts')

</body>
</html>
