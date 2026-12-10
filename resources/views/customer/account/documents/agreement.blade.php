
@extends('layouts.customer')

@section('title', 'Savings Agreement')
@section('page_heading', 'Savings Agreement')

@section('dashboard-content')

<div class="mx-auto max-w-4xl space-y-6">

    <a href="{{ route(
            'customer.documents.index',
            ['type' => 'agreements']
        ) }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Agreements

    </a>

    <section class="rounded-2xl border bg-white p-6">

        <div class="flex flex-wrap items-start
                    justify-between gap-4">

            <div>

                <p class="text-xs font-semibold uppercase
                          tracking-wider text-emerald-700">

                    EasySaveGH Savings Agreement

                </p>

                <h2 class="mt-2 text-2xl font-bold">

                    {{ $acceptance->agreement->title }}

                </h2>

                <p class="mt-2 text-sm text-slate-500">

                    Agreement Version
                    {{ $acceptance->agreement->version }}

                </p>

            </div>

            <a href="{{ route(
                    'customer.documents.agreements.download',
                    $acceptance
                ) }}"
               class="rounded-xl bg-emerald-600
                      px-5 py-3 text-sm font-semibold
                      text-white">

                Download PDF

            </a>

        </div>

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">
            Acceptance Information
        </h3>

        <dl class="mt-5 grid gap-5 text-sm
                   sm:grid-cols-2">

            <div>

                <dt class="text-slate-500">
                    Customer Reference
                </dt>

                <dd class="mt-1 font-semibold">

                    {{ $acceptance->user_id }}

                </dd>

            </div>

            <div>

                <dt class="text-slate-500">
                    Savings Challenge
                </dt>

                <dd class="mt-1 font-semibold">

                    {{ $acceptance->challenge->name }}

                </dd>

            </div>

            <div>

                <dt class="text-slate-500">
                    Challenge Reference
                </dt>

                <dd class="mt-1 font-semibold">

                    {{ $acceptance->challenge->challenge_code }}

                </dd>

            </div>

            <div>

                <dt class="text-slate-500">
                    Accepted On
                </dt>

                <dd class="mt-1 font-semibold">

                    {{ $acceptance->accepted_at
                        ->timezone('Africa/Accra')
                        ->format('d M Y, H:i:s') }}

                    GMT

                </dd>

            </div>

        </dl>

    </section>

    <section class="rounded-2xl border bg-white
                    p-6 sm:p-8">

        <h3 class="mb-6 text-lg font-bold">
            Agreement Terms
        </h3>

        <div class="whitespace-pre-wrap break-words
                    text-sm leading-7 text-slate-700">{{ $acceptance->agreement->content }}</div>

    </section>

    <section class="space-y-4 rounded-2xl
                    border bg-white p-6">

        <h3 class="font-bold">
            Document Integrity
        </h3>

        <p class="text-sm text-emerald-700">

            Agreement content matches the recorded
            acceptance hash.

        </p>

        <div>

            <p class="text-xs text-slate-500">
                Agreement SHA-256 Hash
            </p>

            <p class="mt-1 break-all font-mono
                      text-xs text-slate-600">

                {{ $acceptance->agreement_hash }}

            </p>

        </div>

        <div>

            <p class="text-xs text-slate-500">
                Recorded Schedule Hash
            </p>

            <p class="mt-1 break-all font-mono
                      text-xs text-slate-600">

                {{ $acceptance->schedule_hash }}

            </p>

        </div>

        <p class="text-xs leading-5 text-slate-500">

            This document represents the agreement version
            associated with your recorded acceptance.
            The schedule hash is retained as acceptance
            evidence.

        </p>

    </section>

    <a href="{{ route(
            'customer.savings.show',
            $acceptance->challenge
        ) }}"
       class="inline-block rounded-xl border
              bg-white px-5 py-3 text-sm font-semibold">

        View Related Savings Challenge

    </a>

</div>

@endsection
