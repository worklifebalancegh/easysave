
@extends('layouts.customer')

@section('title', 'Nomination Details')
@section('page_heading', 'Nomination Details')

@section('dashboard-content')

<div class="mx-auto max-w-4xl space-y-6">

    <a href="{{ route('customer.beneficiaries.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Beneficiaries

    </a>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="text-xl font-bold">

            Nomination Version {{ $nomination->version }}

        </h2>

        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">

            <div>
                <dt class="text-slate-500">Record Type</dt>
                <dd class="font-semibold">
                    {{ ucfirst($nomination->type) }}
                </dd>
            </div>

            <div>
                <dt class="text-slate-500">Accepted On</dt>
                <dd class="font-semibold">
                    {{ $nomination->accepted_at
                        ->format('d M Y, H:i') }}
                </dd>
            </div>

            <div class="sm:col-span-2">
                <dt class="text-slate-500">Reference</dt>
                <dd class="break-all">
                    {{ $nomination->reference }}
                </dd>
            </div>

        </dl>

    </section>

    @foreach($nomination->beneficiaries as $beneficiary)

        <section class="rounded-2xl border bg-white p-6">

            <div class="flex justify-between">

                <h3 class="font-bold">
                    {{ $beneficiary->full_name }}
                </h3>

                <p class="text-xl font-bold text-emerald-700">
                    {{ $beneficiary->allocation_percentage }}%
                </p>

            </div>

            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">

                <div>
                    <dt class="text-slate-500">Relationship</dt>
                    <dd>{{ $beneficiary->relationship_label }}</dd>
                </div>

                <div>
                    <dt class="text-slate-500">Phone Number</dt>
                    <dd>{{ $beneficiary->phone_number }}</dd>
                </div>

                <div>
                    <dt class="text-slate-500">Date of Birth</dt>
                    <dd>
                        {{ $beneficiary->date_of_birth
                            ?? 'Not provided' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-slate-500">Address</dt>
                    <dd>
                        {{ $beneficiary->residential_address
                            ?? 'Not provided' }}
                    </dd>
                </div>

            </dl>

        </section>

    @endforeach

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">
            Accepted Declaration
        </h3>

        <p class="mt-4 whitespace-pre-wrap
                  text-sm leading-7 text-slate-600">{{ $nomination->declaration_text }}</p>

        <p class="mt-4 text-xs text-slate-500">

            Declaration version:
            {{ $nomination->declaration_version }}

        </p>

    </section>

</div>

@endsection
