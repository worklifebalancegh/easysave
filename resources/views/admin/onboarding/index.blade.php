@extends('layouts.admin')
@section('title', 'Customer Onboarding Center')
@section('page_heading', 'Customer Onboarding Center')
@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div><h2 class="text-2xl font-bold tracking-tight">Customer onboarding</h2>
            <p class="mt-1 text-sm text-slate-500">Register customers and prepare savings plans for their confirmation.</p></div>
        <a href="{{ route('admin.onboarding.create') }}" class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">+ Register customer</a>
    </div>
    @if($errors->any())<p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</p>@endif
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b p-4">
            <div><h3 class="font-semibold">{{ $search ? 'Matching customers' : 'Staff-registered customers' }}</h3><p class="text-xs text-slate-500">{{ $customers->total() }} accounts</p></div>
            <form method="GET" action="{{ route('admin.onboarding.index') }}" class="flex flex-wrap gap-2">
                <input type="search" name="search" aria-label="Search customer" value="{{ $search }}" minlength="2" maxlength="120" placeholder="Name, email or phone" class="min-w-0 rounded-lg border-slate-300 text-sm">
                <button class="rounded-lg border px-4 py-2 text-sm font-semibold">Search</button>
                @if($search)<a href="{{ route('admin.onboarding.index') }}" class="px-2 py-2 text-sm text-emerald-800">Clear</a>@endif
            </form>
        </div>
        <div class="overflow-x-auto"><table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs text-slate-600"><tr><th scope="col" class="p-4">Customer</th><th scope="col" class="p-4">Account</th><th scope="col" class="p-4">Email</th><th scope="col" class="p-4">KYC</th><th scope="col" class="p-4">Action</th></tr></thead>
            <tbody class="divide-y">
                @forelse($customers as $customer)
                <tr>
                    <td class="p-4"><p class="font-semibold">{{ $customer->name }}</p><p class="text-xs text-slate-500">{{ $customer->phone }}</p><p class="break-all text-xs text-slate-500">{{ $customer->email }}</p></td>
                    <td class="p-4 capitalize">{{ $customer->account_status }} @if(!$customer->is_active)<span class="text-xs text-red-700">(Disabled)</span>@endif</td>
                    <td class="p-4">{{ $customer->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}</td>
                    <td class="p-4 capitalize">{{ $customer->customerProfile?->kyc_status ?? 'No profile' }}</td>
                    <td class="whitespace-nowrap p-4"><a href="{{ route('admin.onboarding.show', $customer) }}" class="rounded-lg border px-3 py-2 text-xs font-semibold text-emerald-800">Open onboarding</a></td>
                </tr>
                @empty
                <tr><td colspan="5" class="p-8 text-center text-slate-500">No customers found. Search existing customers or register a new account.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($customers->hasPages())<div class="border-t p-4">{{ $customers->links() }}</div>@endif
    </section>
</div>
@endsection
