@extends('layouts.customer')
@section('title', 'Prepared Savings Plans')
@section('page_heading', 'Prepared Savings Plans')
@section('dashboard-content')
<div class="space-y-5">
    <div><h2 class="text-2xl font-bold">Prepared savings plans</h2><p class="mt-1 text-sm text-slate-500">Review plans prepared by EasySaveGH staff. Nothing is enrolled until you confirm.</p></div>
    @unless($eligible)
        <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">You may review your plans now, but account approval and identity verification are required before accepting.</p>
    @endunless
    <div class="grid gap-4 md:grid-cols-2">
        @forelse($drafts as $draft)
            <article class="space-y-3 rounded-xl border border-slate-200 bg-white p-5">
                <div class="flex flex-wrap justify-between gap-2"><h3 class="font-semibold">{{ $draft->name ?: $draft->product?->name }}</h3><span class="text-xs capitalize text-slate-500">{{ str($draft->status)->replace('_',' ') }}</span></div>
                <p class="text-xl font-bold text-emerald-800">GHS {{ $draft->target_amount }}</p>
                <p class="text-sm text-slate-600">Base contribution GHS {{ $draft->amount }} · Start {{ $draft->start_date->format('d M Y') }}</p>
                @if($draft->status === 'awaiting_acceptance')
                    <a href="{{ route('customer.onboarding.show', $draft) }}" class="inline-block rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Review plan</a>
                @elseif($draft->challenge)
                    <a href="{{ route('customer.savings.show', $draft->challenge) }}" class="text-sm font-semibold text-emerald-800">View enrollment &rarr;</a>
                @endif
            </article>
        @empty
            <p class="rounded-xl border bg-white p-5 text-sm text-slate-500">No staff-prepared savings plans yet.</p>
        @endforelse
    </div>
    {{ $drafts->links() }}
</div>
@endsection
