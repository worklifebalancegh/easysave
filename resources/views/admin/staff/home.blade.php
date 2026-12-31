@extends('layouts.admin')
@section('title', 'Staff Workspace')
@section('page_heading', 'Staff Workspace')
@section('content')
@php
    $workspaceGroups = collect($links)->filter(fn ($link) => \Illuminate\Support\Facades\Route::has($link['route']))->groupBy(fn ($link) => match (true) {
        str_starts_with($link['route'], 'admin.customers.'), str_starts_with($link['route'], 'admin.onboarding.') => 'Customers',
        str_starts_with($link['route'], 'admin.savings-payouts.') => 'Payouts',
        str_starts_with($link['route'], 'admin.savings-'), str_starts_with($link['route'], 'admin.payments.') => 'Savings & payments',
        str_starts_with($link['route'], 'admin.finance.') => 'Finance',
        str_starts_with($link['route'], 'admin.support.') => 'Customer support',
        default => 'Operations',
    });
@endphp
<div class="space-y-5">
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <h2 class="text-2xl font-bold tracking-tight">Welcome, {{ auth()->user()->name }}</h2>
        <p class="mt-2 text-sm text-slate-600">{{ auth()->user()->getRoleNames()->reject(fn ($name) => $name === 'staff')->map(fn ($name) => str($name)->replace('_', ' ')->title())->implode(', ') }}</p>
    </section>
    <div class="grid items-start gap-5 md:grid-cols-2">
        @forelse($workspaceGroups as $group => $items)
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <h3 class="border-b border-slate-100 px-5 py-4 text-sm font-semibold">{{ $group }}</h3>
                <div class="divide-y divide-slate-100">
                    @foreach($items as $link)
                        <a href="{{ route($link['route']) }}" class="flex items-center justify-between gap-3 px-5 py-4 text-sm font-medium text-emerald-800 hover:bg-emerald-50">
                            {{ $link['label'] }} <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @empty
            <p class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600 md:col-span-2">No workspace access is available. Contact your administrator.</p>
        @endforelse
    </div>
</div>
@endsection
