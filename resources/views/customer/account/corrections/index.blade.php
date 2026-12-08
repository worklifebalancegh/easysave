
@extends('layouts.customer')

@section('title', 'My Correction Requests')
@section('page_heading', 'Profile Corrections')

@section('dashboard-content')

<div class="mx-auto max-w-5xl space-y-6">

    <a href="{{ route('customer.account.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Account

    </a>

    <section class="flex flex-wrap items-center
                    justify-between gap-4
                    rounded-2xl border bg-white p-6">

        <div>

            <h2 class="text-xl font-bold">
                Profile Correction Requests
            </h2>

            <p class="mt-2 text-sm text-slate-500">

                Submit and track changes to your
                registered personal information.

            </p>

        </div>

        <a href="{{ route('customer.corrections.create') }}"
           class="rounded-xl bg-emerald-600
                  px-5 py-3 text-sm font-semibold text-white">

            New Correction Request

        </a>

    </section>

    @forelse($corrections as $correction)

        @php

            $statusClass = match ($correction->status) {
                'approved' =>
                    'bg-emerald-50 text-emerald-700',
                'rejected' =>
                    'bg-red-50 text-red-700',
                default =>
                    'bg-amber-50 text-amber-700',
            };

        @endphp

        <article class="rounded-2xl border bg-white p-6">

            <div class="flex flex-wrap items-center
                        justify-between gap-3">

                <div>

                    <h3 class="font-bold">

                        {{ $correction->field_label }}

                    </h3>

                    <p class="mt-1 text-xs text-slate-500">

                        Submitted:
                        {{ $correction->created_at
                            ->format('d M Y, H:i') }}

                    </p>

                </div>

                <span class="rounded-full px-3 py-1
                             text-xs font-semibold
                             {{ $statusClass }}">

                    {{ $correction->status_label }}

                </span>

            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">

                <div class="rounded-xl bg-slate-50 p-4">

                    <p class="text-xs text-slate-500">
                        Original Information
                    </p>

                    <p class="mt-2 break-words text-sm font-medium">

                        {{ $correction->current_value
                            ?? 'Not provided' }}

                    </p>

                </div>

                <div class="rounded-xl bg-slate-50 p-4">

                    <p class="text-xs text-slate-500">
                        Requested Information
                    </p>

                    <p class="mt-2 break-words text-sm font-medium">

                        {{ $correction->proposed_value }}

                    </p>

                </div>

            </div>

            <div class="mt-4 text-sm">

                <p class="font-semibold">Reason</p>

                <p class="mt-1 whitespace-pre-wrap text-slate-600">{{ $correction->reason }}</p>

            </div>

            @if($correction->reviewed_at)

                <div class="mt-5 border-t pt-4">

                    <p class="text-xs text-slate-500">

                        Reviewed on
                        {{ $correction->reviewed_at
                            ->format('d M Y, H:i') }}

                    </p>

                    <p class="mt-2 whitespace-pre-wrap text-sm text-slate-700">{{ $correction->review_notes }}</p>

                </div>

            @endif

            @if($correction->status === 'approved'
                && auth()->user()->customerProfile
                    ->kyc_status !== 'verified')

                <a href="{{ route('customer.kyc.show') }}"
                   class="mt-4 inline-flex rounded-lg
                          bg-emerald-600 px-4 py-2.5
                          text-sm font-semibold text-white">

                    Complete Identity Verification

                </a>

            @endif

            <p class="mt-4 break-all text-xs text-slate-400">

                Reference: {{ $correction->reference }}

            </p>

        </article>

    @empty

        <div class="rounded-2xl border bg-white
                    p-10 text-center">

            <h3 class="font-bold">
                No Correction Requests
            </h3>

            <p class="mt-2 text-sm text-slate-500">

                Your profile correction requests
                will appear here.

            </p>

        </div>

    @endforelse

    {{ $corrections->links() }}

</div>

@endsection
