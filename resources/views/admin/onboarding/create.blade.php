@extends('layouts.admin')
@section('title', 'Register Customer')
@section('page_heading', 'Register Customer')
@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    <a href="{{ route('admin.onboarding.index') }}" class="text-sm font-semibold text-emerald-800">&larr; Onboarding center</a>
    <div><h2 class="text-2xl font-bold">New customer account</h2><p class="mt-1 text-sm text-slate-500">Enter the customer's own contact and residential details. They will set their own password.</p></div>
    @if($errors->any())<div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('admin.onboarding.store') }}" class="space-y-5">
        @csrf
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold">Personal details</h3>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-medium">Full name<input name="name" required maxlength="255" value="{{ old('name') }}" autocomplete="name" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-sm font-medium">Customer email<input name="email" type="email" required maxlength="255" value="{{ old('email') }}" autocomplete="email" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-sm font-medium">Phone (10 digits)<input name="phone" type="tel" required pattern="[0-9]{10}" maxlength="10" value="{{ old('phone') }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
            </div>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold">Residential details</h3>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-medium sm:col-span-2">Residential address<textarea name="residential_address" required maxlength="1000" rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ old('residential_address') }}</textarea></label>
                <label class="text-sm font-medium">City<input name="city" required maxlength="100" value="{{ old('city') }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-sm font-medium">Region<input name="region" required maxlength="100" value="{{ old('region') }}" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
            </div>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold">Account setup</h3>
            <p class="mt-2 text-sm text-slate-600">A password setup link is requested for the customer's email. Email verification, identity verification and administrative account approval remain required. Do not enter your own email or choose a password for the customer.</p>
            <label class="mt-4 flex items-start gap-3 rounded-lg bg-slate-50 p-3 text-sm"><input type="checkbox" required name="confirmed_customer_request" value="1" @checked(old('confirmed_customer_request')) class="mt-0.5 rounded text-emerald-700"><span>The customer has requested this account and provided these contact and address details. I am not accepting a savings agreement for them.</span></label>
            <div class="mt-5 flex flex-wrap justify-end gap-3">
                <a href="{{ route('admin.onboarding.index') }}" class="rounded-lg border px-4 py-2.5 text-sm font-semibold">Cancel</a>
                <button class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white">Register &amp; send setup link</button>
            </div>
        </section>
    </form>
</div>
@endsection
