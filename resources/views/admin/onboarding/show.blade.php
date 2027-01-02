@extends('layouts.admin')
@section('title', 'Customer Onboarding')
@section('page_heading', 'Customer Onboarding')
@section('content')
<div class="space-y-5">
    <a href="{{ route('admin.onboarding.index') }}" class="text-sm font-semibold text-emerald-800">&larr; Onboarding center</a>
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap justify-between gap-3">
            <div><h2 class="text-2xl font-bold">{{ $customer->name }}</h2><p class="mt-1 break-all text-sm text-slate-500">{{ $customer->email }} · {{ $customer->phone }}</p></div>
            @can('customers.view')
                <a href="{{ route('admin.customers.show', $customer) }}" class="text-sm font-semibold text-emerald-800">Open customer record &rarr;</a>
            @endcan
        </div>
        <dl class="mt-5 grid gap-4 border-t pt-4 sm:grid-cols-3">
            <div><dt class="text-xs text-slate-500">Account status</dt><dd class="font-semibold capitalize">{{ $customer->account_status }}{{ $customer->is_active ? '' : ' · Disabled' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Email verification</dt><dd class="font-semibold">{{ $customer->hasVerifiedEmail() ? 'Verified' : 'Pending' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Identity verification</dt><dd class="font-semibold capitalize">{{ $customer->customerProfile?->kyc_status ?? 'No profile' }}</dd></div>
        </dl>
        @if(auth()->user()->can('customers.onboard') && auth()->user()->can('kyc.submit-assisted') && $customer->customerProfile && $customer->is_active && in_array($customer->account_status, ['pending','approved'], true))
            <a href="{{ route('admin.onboarding.kyc.create', $customer) }}" class="mt-4 inline-block rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">{{ in_array($customer->customerProfile->kyc_status, ['unverified','rejected'], true) ? 'Submit KYC documents' : 'View KYC status' }}</a>
        @endif
        @if($customer->onboarded_by_staff_id && $customer->is_active && !$customer->hasVerifiedEmail() && in_array($customer->account_status, ['pending', 'approved'], true))
            <form method="POST" action="{{ route('admin.onboarding.invite', $customer) }}" class="mt-4">@csrf
                <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Resend password setup link</button>
            </form>
        @endif
    </section>
    @if($errors->any())<div role="alert" class="rounded-xl bg-red-50 p-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold">Prepare savings package</h3>
            <p class="mt-1 text-sm text-slate-500">This prepares a draft only. The customer must confirm the schedule and agreement after account and KYC approval.</p>
            @if($customer->is_active && in_array($customer->account_status, ['pending','approved'], true) && $products->isNotEmpty())
                <form method="POST" action="{{ route('admin.onboarding.prepare', $customer) }}" class="mt-4 space-y-4">@csrf
                    <label class="block text-sm font-medium">Savings package
                        <select name="savings_product_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <option value="">Select package</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" @selected((string)old('savings_product_id') === (string)$product->id)>{{ $product->name }} · {{ $product->frequency }} · {{ $product->amount_rule }} · {{ $product->periods }} periods · Min GHS {{ $product->minimum_amount }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium">Custom challenge name (optional)<input name="name" maxlength="150" value="{{ old('name') }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-sm font-medium">Base contribution (GHS)<input name="amount" required inputmode="decimal" pattern="[0-9]{1,13}(\.[0-9]{1,2})?" maxlength="16" value="{{ old('amount') }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium">Start date<input type="date" name="start_date" required min="{{ now('Africa/Accra')->toDateString() }}" value="{{ old('start_date', now('Africa/Accra')->toDateString()) }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                    </div>
                    <p class="text-xs text-slate-500">Choose a start date consistent with the product rules, allowing time for verification and acceptance. The system calculates the target and contribution schedule.</p>
                    <label class="flex gap-2 rounded-lg bg-slate-50 p-3 text-sm"><input type="checkbox" name="confirmed_plan_request" required value="1" @checked(old('confirmed_plan_request')) class="mt-0.5 rounded text-emerald-700">Customer requested this plan for review; I am not accepting terms on their behalf.</label>
                    <button class="w-full rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white">Prepare for customer confirmation</button>
                </form>
            @else
                <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">The customer account is restricted or no active products with a published agreement are available.</p>
            @endif
        </section>
        <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b p-5"><h3 class="font-semibold">Prepared plans</h3><p class="mt-1 text-xs text-slate-500">A plan is not an enrollment until the customer accepts it.</p></div>
            <div class="divide-y">
                @forelse($drafts as $draft)
                    <article class="space-y-2 p-4">
                        <div class="flex flex-wrap justify-between gap-2"><p class="font-semibold">{{ $draft->name ?: $draft->product?->name }}</p><span class="text-xs font-medium capitalize text-slate-600">{{ str($draft->status)->replace('_',' ') }}</span></div>
                        <p class="text-sm text-slate-600">Base GHS {{ $draft->amount }} · Target GHS {{ $draft->target_amount }}</p>
                        <p class="text-xs text-slate-500">{{ $draft->start_date->format('d M Y') }} – {{ $draft->end_date->format('d M Y') }}</p>
                        @if($draft->challenge)<p class="text-xs text-emerald-800">Enrollment: {{ $draft->challenge->challenge_code }}</p>@endif
                        @if($draft->status === 'awaiting_acceptance')
                            <form method="POST" action="{{ route('admin.onboarding.cancel', $draft) }}" onsubmit="return confirm('Cancel this prepared savings plan?')">@csrf @method('PATCH')
                                <button class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-700">Cancel plan</button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="p-5 text-sm text-slate-500">No plans prepared yet.</p>
                @endforelse
            </div>
            @if($drafts->hasPages())<div class="border-t p-4">{{ $drafts->links() }}</div>@endif
        </section>
    </div>
</div>
@endsection
