
@extends('layouts.admin')

@section('title', 'Customer Beneficiaries')
@section('page_heading', 'Customer Beneficiaries')

@section('content')

<div class="space-y-6">

    <a href="{{ route('admin.customers.show', $customer) }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; Customer Account

    </a>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="text-xl font-bold">
            {{ $customer->name }}
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            {{ $customer->email }}
        </p>

        <p class="mt-4 text-sm text-slate-600">

            Next of kin and beneficiary nomination records.
            This interface is read-only.

        </p>

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">Next of Kin</h3>

        @if($customer->customerProfile)

            @php($profile = $customer->customerProfile)

            <dl class="mt-5 grid gap-5 text-sm sm:grid-cols-2">

                <div>
                    <dt class="text-slate-500">Full Name</dt>
                    <dd class="font-semibold">
                        {{ $profile->emergency_contact_name
                            ?? 'Not provided' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-slate-500">Phone Number</dt>
                    <dd>
                        {{ $profile->emergency_contact_phone
                            ?? 'Not provided' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-slate-500">Relationship</dt>
                    <dd>
                        {{ config(
                            'beneficiaries.relationships.'
                                . $profile->next_of_kin_relationship,
                            'Not provided'
                        ) }}
                    </dd>
                </div>

                <div>
                    <dt class="text-slate-500">Address</dt>
                    <dd>
                        {{ $profile->next_of_kin_address
                            ?? 'Not provided' }}
                    </dd>
                </div>

            </dl>

        @else

            <p class="mt-3 text-sm text-slate-500">
                Customer profile unavailable.
            </p>

        @endif

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">Current Beneficiary Nomination</h3>

        @if($current && !$current->isRevoked())

            <p class="mt-2 text-sm text-slate-500">

                Version {{ $current->version }}
                &middot;
                {{ $current->accepted_at->format('d M Y, H:i') }}

            </p>

            <div class="mt-5 overflow-x-auto">

                <table class="w-full text-left text-sm">

                    <thead class="bg-slate-50">

                        <tr>
                            <th class="p-3">Beneficiary</th>
                            <th class="p-3">Relationship</th>
                            <th class="p-3">Phone</th>
                            <th class="p-3">Allocation</th>
                        </tr>

                    </thead>

                    <tbody class="divide-y">

                        @foreach($current->beneficiaries as $beneficiary)

                            <tr>
                                <td class="p-3">
                                    {{ $beneficiary->full_name }}
                                </td>
                                <td class="p-3">
                                    {{ $beneficiary->relationship_label }}
                                </td>
                                <td class="p-3">
                                    {{ $beneficiary->phone_number }}
                                </td>
                                <td class="p-3 font-semibold">
                                    {{ $beneficiary->allocation_percentage }}%
                                </td>
                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

        @else

            <p class="mt-4 text-sm text-slate-500">
                No current beneficiary nomination.
            </p>

        @endif

    </section>

    <section class="space-y-4 rounded-2xl
                    border bg-white p-6">

        <h3 class="font-bold">Nomination History</h3>

        @forelse($history as $nomination)

            <details class="rounded-xl border p-4">

                <summary class="cursor-pointer
                                text-sm font-semibold">

                    Version {{ $nomination->version }}

                    &middot;

                    {{ ucfirst($nomination->type) }}

                    &middot;

                    {{ $nomination->accepted_at->format('d M Y') }}

                    @if($current?->id === $nomination->id)
                        &middot; Latest
                    @endif

                </summary>

                <div class="mt-4 space-y-4 text-sm">

                    @foreach($nomination->beneficiaries as $beneficiary)

                        <div class="rounded-lg bg-slate-50 p-3">

                            <p class="font-semibold">

                                {{ $beneficiary->full_name }}

                                &mdash;

                                {{ $beneficiary->allocation_percentage }}%

                            </p>

                            <p>{{ $beneficiary->relationship_label }}</p>
                            <p>{{ $beneficiary->phone_number }}</p>
                            <p>{{ $beneficiary->date_of_birth ?? 'DOB not provided' }}</p>
                            <p>{{ $beneficiary->residential_address ?? 'Address not provided' }}</p>

                        </div>

                    @endforeach

                    <div>

                        <p class="font-semibold">
                            Accepted Declaration
                        </p>

                        <p class="mt-2 leading-6 text-slate-600">

                            {{ $nomination->declaration_text }}

                        </p>

                    </div>

                    <p class="break-all text-xs text-slate-500">

                        Reference: {{ $nomination->reference }}

                    </p>

                </div>

            </details>

        @empty

            <p class="text-sm text-slate-500">
                No nomination history available.
            </p>

        @endforelse

        {{ $history->links() }}

    </section>

</div>

@endsection
