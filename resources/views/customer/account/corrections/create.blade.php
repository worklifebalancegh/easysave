
@extends('layouts.customer')

@section('title', 'Request Profile Correction')
@section('page_heading', 'Profile Correction')

@section('dashboard-content')

<div class="mx-auto max-w-3xl space-y-6">

    <a href="{{ route('customer.corrections.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Correction Requests

    </a>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="text-xl font-bold">
            Request Profile Correction
        </h2>

        <p class="mt-2 text-sm leading-6 text-slate-500">

            Submit a request to correct your registered
            personal information. Your existing information
            will remain unchanged until the request is approved.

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

    @if($hasPendingRequest)

        <div class="rounded-xl bg-amber-50 p-5
                    text-sm text-amber-800">

            You already have a correction request
            awaiting review. Please wait for its outcome.

        </div>

    @elseif($profile->kyc_status === 'pending')

        <div class="rounded-xl bg-amber-50 p-5
                    text-sm text-amber-800">

            Your identity verification is currently
            under review. Please wait until it is completed.

        </div>

    @else

        @php

            $currentValues = [
                'name' => $customer->name,
                'date_of_birth' =>
                    $profile->date_of_birth?->format('Y-m-d'),
                'gender' => $profile->gender,
                'residential_address' =>
                    $profile->residential_address,
                'digital_address' =>
                    $profile->digital_address,
                'city' => $profile->city,
                'region' => $profile->region,
            ];

        @endphp

        <form method="POST"
              action="{{ route('customer.corrections.store') }}"
              x-data="{
                  field: @js(old('field', '')),
                  proposed: @js(old('proposed_value', '')),
                  values: @js($currentValues),
                  accepted: false
              }"
              class="space-y-6 rounded-2xl
                     border bg-white p-6">

            @csrf

            <div>

                <label class="mb-2 block text-sm font-semibold"
                       for="field">

                    Information to Correct

                </label>

                <select name="field"
                        id="field"
                        x-model="field"
                        @change="proposed = ''"
                        required
                        class="w-full rounded-xl
                               border-slate-300 p-3">

                    <option value="">
                        Select Information
                    </option>

                    @foreach($fields as $value => $label)

                        <option value="{{ $value }}">
                            {{ $label }}
                        </option>

                    @endforeach

                </select>

            </div>

            <div x-show="field" x-cloak>

                <p class="mb-2 text-sm font-semibold">
                    Current Registered Information
                </p>

                <div class="whitespace-pre-wrap rounded-xl
                            border bg-slate-50 p-3
                            text-sm text-slate-600"
                     x-text="values[field] || 'Not provided'">
                </div>

            </div>

            <div x-show="field" x-cloak>

                <label class="mb-2 block text-sm font-semibold">
                    Corrected Information
                </label>

                <template x-if="field === 'date_of_birth'">

                    <input type="date"
                           name="proposed_value"
                           x-model="proposed"
                           required
                           max="{{ today('Africa/Accra')
                               ->subDay()->toDateString() }}"
                           class="w-full rounded-xl
                                  border-slate-300 p-3">

                </template>

                <template x-if="field === 'gender'">

                    <select name="proposed_value"
                            x-model="proposed"
                            required
                            class="w-full rounded-xl
                                   border-slate-300 p-3">

                        <option value="">Select Gender</option>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="prefer_not_to_say">
                            Prefer Not to Say
                        </option>

                    </select>

                </template>

                <template x-if="field === 'region'">

                    <select name="proposed_value"
                            x-model="proposed"
                            required
                            class="w-full rounded-xl
                                   border-slate-300 p-3">

                        <option value="">Select Region</option>

                        @foreach($regions as $region)

                            <option value="{{ $region }}">
                                {{ $region }}
                            </option>

                        @endforeach

                    </select>

                </template>

                <template x-if="
                    field &&
                    !['date_of_birth', 'gender', 'region']
                        .includes(field)
                ">

                    <textarea name="proposed_value"
                              x-model="proposed"
                              rows="3"
                              maxlength="1000"
                              required
                              class="w-full rounded-xl
                                     border-slate-300 p-3">
                    </textarea>

                </template>

            </div>

            <div>

                <label for="reason"
                       class="mb-2 block text-sm font-semibold">

                    Reason for Correction

                </label>

                <textarea name="reason"
                          id="reason"
                          rows="4"
                          minlength="20"
                          maxlength="1000"
                          required
                          placeholder="Explain why this information needs to change."
                          class="w-full rounded-xl
                                 border-slate-300 p-3">{{ old('reason') }}</textarea>

                <p class="mt-2 text-xs text-slate-500">

                    Do not include passwords, PINs,
                    verification codes or Ghana Card numbers.

                </p>

            </div>

            <div class="rounded-xl bg-amber-50
                        p-4 text-sm text-amber-800">

                <p class="font-semibold">
                    Identity Reverification
                </p>

                <p class="mt-2 leading-6">

                    If your request is approved, you will
                    need to complete identity verification
                    again before accessing restricted
                    savings services.

                    Your existing savings records will
                    not be affected.

                </p>

            </div>

            <label class="flex items-start gap-3 text-sm">

                <input type="checkbox"
                       name="acknowledge"
                       value="1"
                       x-model="accepted"
                       required
                       class="mt-1 rounded text-emerald-600">

                <span>

                    I confirm that the proposed information
                    is accurate and understand the identity
                    reverification requirements.

                </span>

            </label>

            <button type="submit"
                    :disabled="!field || !proposed || !accepted"
                    class="w-full rounded-xl bg-emerald-600
                           px-5 py-3 font-semibold text-white
                           hover:bg-emerald-700
                           disabled:opacity-50">

                Submit Correction Request

            </button>

        </form>

    @endif

</div>

@endsection
