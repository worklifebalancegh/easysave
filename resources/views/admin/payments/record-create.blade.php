@extends('layouts.admin')
@section('title', 'Record Customer Payment')
@section('page_heading', 'Record Customer Payment')
@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <a href="{{ route('admin.payments.record.index') }}" class="text-sm font-semibold text-emerald-800 hover:underline">&larr; Choose another challenge</a>
    <div>
        <h2 class="text-2xl font-bold tracking-tight">Record Mobile Money payment</h2>
        <p class="mt-1 text-sm text-slate-500">Enter the customer's actual transfer details. This creates a pending payment claim only.</p>
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <ul class="list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
        <form method="POST" action="{{ route('admin.payments.record.store', $challenge) }}" class="space-y-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            @csrf
            <h3 class="font-semibold">Payment details</h3>
            @if($destinations->isEmpty())
                <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">No verified receiving accounts are available. Resolve this before recording the claim.</p>
            @endif
            <label class="block text-sm font-medium">Receiving account
                <select name="payment_destination_id" required class="mt-1.5 w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
                    <option value="">Select the account that received the funds</option>
                    @foreach($destinations as $destination)
                        <option value="{{ $destination->id }}" @selected((string) old('payment_destination_id') === (string) $destination->id)>{{ strtoupper($destination->provider) }} · {{ $destination->account_name }} · {{ $destination->phone_number }}</option>
                    @endforeach
                </select>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm font-medium">Amount (GHS)
                    <input name="amount" type="text" inputmode="decimal" required pattern="[0-9]{1,13}(\.[0-9]{1,2})?" maxlength="16" value="{{ old('amount') }}" placeholder="0.00" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
                </label>
                <label class="block text-sm font-medium">Actual sender MoMo number
                    <input name="sender_phone" type="tel" required maxlength="20" value="{{ old('sender_phone') }}" placeholder="0240000000" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
                </label>
            </div>
            <label class="block text-sm font-medium">Transaction reference
                <input name="transaction_reference" required minlength="5" maxlength="120" value="{{ old('transaction_reference') }}" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
                <span class="mt-1 block text-xs text-slate-500">Use the real payment reference; do not generate a new reference.</span>
            </label>
            <label class="block text-sm font-medium">Date and time paid (Ghana time, optional)
                <input type="datetime-local" name="customer_paid_at" max="{{ now('Africa/Accra')->format('Y-m-d\TH:i') }}" value="{{ old('customer_paid_at') }}" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
            </label>
            <label class="block text-sm font-medium">Payment note (optional)
                <textarea name="customer_note" maxlength="1000" rows="3" class="mt-1.5 w-full rounded-lg border-slate-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">{{ old('customer_note') }}</textarea>
                <span class="mt-1 block text-xs text-slate-500">Do not enter PINs, OTPs or sensitive identity details.</span>
            </label>
            <label class="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <input type="checkbox" name="confirmed_on_behalf" value="1" required @checked(old('confirmed_on_behalf')) class="mt-0.5 rounded text-emerald-700">
                <span>I confirm I am recording the actual payment details for the customer and challenge shown. This is not a verification or approval of funds.</span>
            </label>
            <div class="flex flex-wrap justify-end gap-3 border-t border-slate-100 pt-4">
                <a href="{{ route('admin.payments.record.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold">Cancel</a>
                <button type="submit" @disabled($destinations->isEmpty() || bccomp($contribution['available_to_submit'], '0', 2) <= 0) class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50">Record pending payment</button>
            </div>
        </form>
        <aside class="space-y-4">
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold">Customer & challenge</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-xs text-slate-500">Customer</dt><dd class="font-medium">{{ $customer->name }}</dd><dd class="text-xs text-slate-500">{{ $customer->phone }}</dd><dd class="break-all text-xs text-slate-500">{{ $customer->email }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Selected challenge</dt><dd class="font-medium">{{ $challenge->name }}</dd><dd class="text-xs text-slate-500">{{ $challenge->challenge_code }} · {{ str($challenge->status->value)->replace('_',' ')->title() }}</dd></div>
                    <div class="border-t pt-3"><dt class="text-xs text-slate-500">Savings target</dt><dd class="font-semibold">GHS {{ $contribution['target'] }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Approved contributions</dt><dd class="font-semibold">GHS {{ $contribution['contributed'] }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Pending contributions</dt><dd class="font-semibold text-amber-800">GHS {{ $contribution['pending_amount'] }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Available to record</dt><dd class="text-xl font-bold text-emerald-800">GHS {{ $contribution['available_to_submit'] }}</dd></div>
                </dl>
            </section>
        </aside>
    </div>
</div>
@endsection
