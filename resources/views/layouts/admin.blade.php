<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Administration') | EasySaveGH</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
        .admin-nav-section > summary { list-style: none; }
        .admin-nav-section > summary::-webkit-details-marker { display: none; }
        .admin-nav-section[open] > summary .admin-nav-chevron { transform: rotate(90deg); }
        .admin-nav-scroll { scrollbar-width: thin; scrollbar-color: #475569 transparent; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
@php
    $adminUser = auth()->user();
    $staffWorkspace = \App\Support\StaffAccess::isStaff($adminUser);
@endphp
<div x-data="{ sidebarOpen: false, userMenuOpen: false }"
     @keydown.escape.window="if (sidebarOpen) { sidebarOpen = false; $refs.menuToggle.focus() } userMenuOpen = false"
     class="min-h-screen">
    <a href="#admin-main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-lg focus:bg-white focus:p-3">Skip to content</a>
    <div x-cloak x-show="sidebarOpen" @click="sidebarOpen = false"
         class="fixed inset-0 z-40 bg-slate-950/60 lg:hidden" aria-hidden="true"></div>

    <aside id="admin-sidebar" :class="sidebarOpen ? 'visible translate-x-0' : 'invisible -translate-x-full'"
           class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col bg-slate-950 text-slate-200 transition-transform duration-200 lg:visible lg:translate-x-0">
        <div class="flex h-[76px] shrink-0 items-center justify-between border-b border-white/10 px-5">
            <a href="{{ route($staffWorkspace ? 'staff.home' : 'admin.dashboard') }}" class="flex min-w-0 items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-lg font-bold text-white">E</span>
                <span class="min-w-0">
                    <span class="block text-base font-bold tracking-tight text-white">EasySaveGH</span>
                    <span class="block text-xs text-slate-400">{{ $staffWorkspace ? 'Staff workspace' : 'Administration' }}</span>
                </span>
            </a>
            <button type="button" x-ref="closeNav" @click="sidebarOpen = false; $refs.menuToggle.focus()" aria-label="Close navigation"
                    class="rounded-md p-2 text-slate-300 hover:bg-white/10 lg:hidden">&times;</button>
        </div>

        @include('layouts.partials.admin-sidebar', ['adminUser' => $adminUser, 'staffWorkspace' => $staffWorkspace])

        <div class="shrink-0 border-t border-white/10 px-5 py-4">
            <p class="truncate text-sm font-semibold text-white">{{ $adminUser->name }}</p>
            <p class="mt-1 truncate text-xs text-slate-400">{{ $staffWorkspace ? $adminUser->getRoleNames()->reject(fn ($name) => $name === 'staff')->map(fn ($name) => str($name)->replace('_', ' ')->title())->implode(', ') : 'Administrator' }}</p>
        </div>
    </aside>

    <div class="min-h-screen lg:pl-64">
        <header class="sticky top-0 z-30 flex min-h-[76px] items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 sm:px-7">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" x-ref="menuToggle" @click="sidebarOpen = true; $nextTick(() => $refs.closeNav.focus())" :aria-expanded="sidebarOpen.toString()"
                        aria-controls="admin-sidebar" aria-label="Open navigation"
                        class="rounded-lg border border-slate-200 px-3 py-2 text-slate-700 hover:bg-slate-100 lg:hidden">☰</button>
                <div class="min-w-0">
                    <p class="text-xs font-medium text-slate-500">{{ $staffWorkspace ? 'Staff workspace' : 'Management portal' }}</p>
                    <h1 class="truncate text-lg font-bold tracking-tight text-slate-900">@yield('page_heading', 'Administration')</h1>
                </div>
            </div>
            <div class="relative shrink-0" @click.outside="userMenuOpen = false">
                <button type="button" @click="userMenuOpen = !userMenuOpen" :aria-expanded="userMenuOpen.toString()"
                        aria-controls="admin-account-menu" aria-label="Account menu"
                        class="flex items-center gap-2 rounded-lg px-2 py-2 hover:bg-slate-100">
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-800">{{ strtoupper(substr($adminUser->name, 0, 1)) }}</span>
                    <span class="hidden max-w-40 truncate text-sm font-semibold sm:block">{{ $adminUser->name }}</span>
                    <span class="text-slate-500" aria-hidden="true">⌄</span>
                </button>
                <div id="admin-account-menu" x-cloak x-show="userMenuOpen"
                     class="absolute right-0 mt-2 w-48 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="w-full rounded-lg px-3 py-2 text-left text-sm font-medium text-red-700 hover:bg-red-50">Sign out</button>
                    </form>
                </div>
            </div>
        </header>

        <main id="admin-main" class="mx-auto max-w-7xl space-y-6 p-4 sm:p-7">
            @foreach(['success', 'error', 'status', 'warning'] as $type)
                @if(session($type))
                    <div role="{{ $type === 'error' ? 'alert' : 'status' }}"
                         class="rounded-xl border px-4 py-3 text-sm {{ match($type) { 'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800', 'error' => 'border-red-200 bg-red-50 text-red-800', 'warning' => 'border-amber-200 bg-amber-50 text-amber-900', default => 'border-slate-200 bg-white text-slate-700' } }}">
                        {{ session($type) }}
                    </div>
                @endif
            @endforeach
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
