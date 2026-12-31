@extends('layouts.customer')
@section('title', 'Review Prepared Savings Plan')
@section('page_heading', 'Review Prepared Savings Plan')
@section('dashboard-content')
<div class="mx-auto max-w-5xl space-y-5">
    <a href="{{ route('customer.onboarding.index') }}" class="text-sm font-semibold text-emerald-800">&larr; Prepared savings plans</a>
    @if($errors->any())<div role="alert" class="rounded-xl bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>@endif
    @if($review)
        @php
            $product = $review['product'];
            $agreement = $review['agreement'];
            $schedule = $review['schedule'];
        @endphp
        <section class="rounded-xl bg-emerald-800 p-6 text-white">
            <p class="text-sm">{{ $product->name }} · {{ $product->frequency }}</p>
            <h2 class="mt-2 text-2xl font-bold">GHS {{ $schedule['target_amount'] }}</h2>
            <p class="mt-1 text-sm">Savings target · Base GHS {{ $draft->amount }} · {{ count($schedule['schedules']) }} contributions</p>
            <p class="mt-2 text-sm">{{ $schedule['start_date'] }} to {{ $schedule['end_date'] }}</p>
        </section>
        <section class="overflow-hidden rounded-xl border bg-white">
            <h3 class="border-b p-5 font-semibold">Contribution schedule</h3>
            <div class="max-h-96 overflow-auto"><table class="w-full text-left text-sm"><thead class="sticky top-0 bg-slate-50"><tr><th scope="col" class="p-3">Period</th><th scope="col" class="p-3">Date</th><th scope="col" class="p-3">Amount (GHS)</th></tr></thead>
                <tbody class="divide-y">@foreach($schedule['schedules'] as $row)<tr><td class="p-3">{{ $row['period_number'] }}</td><td class="p-3">{{ $row['due_date'] }}</td><td class="p-3">{{ $row['expected_amount'] }}</td></tr>@endforeach</tbody></table>
            </div>
        </section>
        <section class="rounded-xl border bg-white p-5"><h3 class="font-semibold">{{ $agreement->title }}</h3><p class="mt-1 text-xs text-slate-500">Agreement version {{ $agreement->version }}</p><div class="mt-4 max-h-96 overflow-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-4 text-sm leading-7">{{ $agreement->content }}</div></section>
        @if($eligible)
            <form method="POST" action="{{ route('customer.onboarding.accept', $draft) }}" class="space-y-4 rounded-xl border bg-white p-5">@csrf
                <input type="hidden" name="review_token" value="{{ $token }}">
                <label class="flex gap-3 text-sm"><input type="checkbox" required name="accept_terms" value="1" class="mt-1 rounded text-emerald-700"><span>I have reviewed the entire contribution schedule and savings product agreement. I understand the contribution obligations and accept these terms.</span></label>
                <p class="text-sm text-slate-600">Your enrollment will be reviewed by EasySaveGH. No money is collected now; activation requires approval of your first contribution. Your review is valid for 30 minutes.</p>
                <button class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white">Confirm savings enrollment</button>
            </form>
        @else
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Complete account approval and identity verification before confirming this plan.</p>
        @endif
    @else
        <p class="rounded-xl border bg-white p-5 text-sm text-slate-700">{{ $draft->status === 'awaiting_acceptance' ? 'This plan has expired or the product or terms have changed. Ask EasySaveGH to prepare a new plan.' : 'This plan has already been resolved.' }}</p>
    @endif
    @if($draft->status === 'awaiting_acceptance')
        <form method="POST" action="{{ route('customer.onboarding.decline', $draft) }}" onsubmit="return confirm('Decline this prepared plan?')">@csrf @method('PATCH')
            <button class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800">Decline plan</button>
        </form>
    @endif
</div>
@endsection
