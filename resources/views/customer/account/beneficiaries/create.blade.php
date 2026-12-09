
@extends('layouts.customer')

@section('title', 'Nominate Beneficiaries')
@section('page_heading', 'Beneficiary Nomination')

@section('dashboard-content')

@php

    $emptyBeneficiary = [
        'full_name' => '',
        'relationship' => '',
        'phone_number' => '',
        'date_of_birth' => '',
        'residential_address' => '',
        'allocation_percentage' => 100,
    ];

    $initialRows = old(
        'beneficiaries',
        $initialBeneficiaries ?: [$emptyBeneficiary]
    );

@endphp

<div class="mx-auto max-w-4xl space-y-6">

    <a href="{{ route('customer.beneficiaries.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Beneficiaries

    </a>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="text-xl font-bold">
            Nominate Your Beneficiaries
        </h2>

        <p class="mt-2 text-sm leading-6 text-slate-500">

            You can nominate up to
            {{ config('beneficiaries.maximum_beneficiaries') }}
            beneficiaries. Their combined allocation
            must equal exactly 100%.

        </p>

    </section>

    @if($errors->any())

        <div class="rounded-xl bg-red-50 p-4
                    text-sm text-red-700">

            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach

        </div>

    @endif

    <form method="POST"
          action="{{ route('customer.beneficiaries.store') }}"
          x-data="{
              rows: @js(array_values($initialRows)),
              maximum: @js(config('beneficiaries.maximum_beneficiaries')),
              emptyRow: @js($emptyBeneficiary),
              accepted: false,

              get total() {
                  return this.rows.reduce(
                      (sum, row) =>
                          sum + Number(row.allocation_percentage || 0),
                      0
                  );
              },

              get validAllocation() {
                  return this.total === 100
                      && this.rows.length > 0
                      && this.rows.every(row =>
                          Number.isInteger(Number(row.allocation_percentage))
                          && Number(row.allocation_percentage) >= 1
                          && Number(row.allocation_percentage) <= 100
                      );
              },

              addBeneficiary() {

                  if (this.rows.length >= this.maximum) return;

                  this.rows.push({
                      ...this.emptyRow,
                      allocation_percentage:
                          Math.max(1, 100 - this.total)
                  });
              },

              removeBeneficiary(index) {

                  if (this.rows.length > 1) {
                      this.rows.splice(index, 1);
                  }
              }
          }"
          class="space-y-6">

        @csrf

        <input type="hidden"
               name="expected_version"
               value="{{ $current?->version ?? 0 }}">

        <input type="hidden"
               name="declaration_version"
               value="{{ config(
                   'beneficiaries.declaration_version'
               ) }}">

        <section class="rounded-2xl border bg-white p-6">

            <div class="flex items-center justify-between">

                <p class="text-sm font-semibold">
                    Total Allocation
                </p>

                <p class="text-2xl font-bold"
                   :class="validAllocation
                       ? 'text-emerald-700'
                       : 'text-red-600'"
                   x-text="total + '%'">
                </p>

            </div>

            <div class="mt-3 h-3 overflow-hidden
                        rounded-full bg-slate-100">

                <div class="h-full rounded-full"
                     :class="validAllocation
                         ? 'bg-emerald-600'
                         : 'bg-amber-500'"
                     :style="`width: ${Math.min(100, total)}%`">
                </div>

            </div>

            <p class="mt-3 text-xs text-slate-500"
               x-text="rows.length + ' of ' + maximum
                   + ' beneficiaries'">
            </p>

        </section>

        <template x-for="(row, index) in rows" :key="index">

            <section class="space-y-5 rounded-2xl
                            border bg-white p-6">

                <div class="flex items-center justify-between">

                    <h3 class="font-bold"
                        x-text="'Beneficiary ' + (index + 1)">
                    </h3>

                    <button type="button"
                            x-show="rows.length > 1"
                            @click="removeBeneficiary(index)"
                            class="text-sm font-semibold text-red-600">

                        Remove

                    </button>

                </div>

                <div>

                    <label class="mb-2 block text-sm font-semibold">
                        Full Legal Name
                    </label>

                    <input type="text"
                           :name="`beneficiaries[${index}][full_name]`"
                           x-model="row.full_name"
                           maxlength="150"
                           required
                           class="w-full rounded-xl border-slate-300">

                </div>

                <div class="grid gap-5 sm:grid-cols-2">

                    <div>

                        <label class="mb-2 block text-sm font-semibold">
                            Relationship
                        </label>

                        <select
                            :name="`beneficiaries[${index}][relationship]`"
                            x-model="row.relationship"
                            required
                            class="w-full rounded-xl border-slate-300">

                            <option value="">Select Relationship</option>

                            @foreach($relationships as $value => $label)

                                <option value="{{ $value }}">
                                    {{ $label }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                    <div>

                        <label class="mb-2 block text-sm font-semibold">
                            Phone Number
                        </label>

                        <input type="tel"
                               :name="`beneficiaries[${index}][phone_number]`"
                               x-model="row.phone_number"
                               required
                               placeholder="024XXXXXXX"
                               class="w-full rounded-xl border-slate-300">

                    </div>

                    <div>

                        <label class="mb-2 block text-sm font-semibold">
                            Date of Birth (Optional)
                        </label>

                        <input type="date"
                               :name="`beneficiaries[${index}][date_of_birth]`"
                               x-model="row.date_of_birth"
                               max="{{ today('Africa/Accra')->toDateString() }}"
                               class="w-full rounded-xl border-slate-300">

                    </div>

                    <div>

                        <label class="mb-2 block text-sm font-semibold">
                            Allocation (%)
                        </label>

                        <input type="number"
                               :name="`beneficiaries[${index}][allocation_percentage]`"
                               x-model.number="row.allocation_percentage"
                               min="1"
                               max="100"
                               step="1"
                               required
                               class="w-full rounded-xl border-slate-300">

                    </div>

                </div>

                <div>

                    <label class="mb-2 block text-sm font-semibold">
                        Residential Address (Optional)
                    </label>

                    <textarea
                        :name="`beneficiaries[${index}][residential_address]`"
                        x-model="row.residential_address"
                        maxlength="500"
                        rows="2"
                        class="w-full rounded-xl border-slate-300">
                    </textarea>

                </div>

            </section>

        </template>

        <button type="button"
                @click="addBeneficiary()"
                :disabled="rows.length >= maximum"
                class="w-full rounded-xl border-2 border-dashed
                       border-emerald-300 p-4 text-sm font-semibold
                       text-emerald-700 disabled:opacity-50">

            + Add Another Beneficiary

        </button>

        <section class="space-y-5 rounded-2xl
                        border bg-white p-6">

            <h3 class="font-bold">
                Beneficiary Declaration
            </h3>

            <div class="rounded-xl bg-slate-50 p-4
                        text-sm leading-7 text-slate-600">

                {{ config('beneficiaries.declaration') }}

            </div>

            <p class="text-xs text-slate-500">

                Declaration version:
                {{ config('beneficiaries.declaration_version') }}

            </p>

            <label class="flex items-start gap-3 text-sm">

                <input type="checkbox"
                       name="accept_declaration"
                       value="1"
                       x-model="accepted"
                       required
                       class="mt-1 rounded text-emerald-600">

                <span>
                    I have read and accept the
                    beneficiary declaration.
                </span>

            </label>

            <button type="submit"
                    :disabled="!validAllocation || !accepted"
                    class="w-full rounded-xl bg-emerald-600
                           px-5 py-3 font-semibold text-white
                           disabled:opacity-50">

                Confirm Beneficiary Nomination

            </button>

        </section>

    </form>

</div>

@endsection
