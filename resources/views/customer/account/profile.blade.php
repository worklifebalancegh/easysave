
@extends('layouts.customer')

@section('title', 'Personal Information')
@section('page_heading', 'Personal Information')

@section('dashboard-content')

@php


    $canEditIdentity =
      $profile->canEditPersonalInformation()
      && !$profile->correctionRequests()
          ->where('status', 'pending')
          ->exists();

    $regions = [
        'Ahafo',
        'Ashanti',
        'Bono',
        'Bono East',
        'Central',
        'Eastern',
        'Greater Accra',
        'North East',
        'Northern',
        'Oti',
        'Savannah',
        'Upper East',
        'Upper West',
        'Volta',
        'Western',
        'Western North',
    ];

@endphp

<div class="mx-auto max-w-5xl space-y-6">

    <a href="{{ route('customer.account.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; Back to My Account

    </a>


    {{-- Page Introduction --}}

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="text-xl font-bold text-slate-900">

            Personal Information

        </h2>

        <p class="mt-2 text-sm leading-6 text-slate-500">

            Keep your personal information accurate
            and up to date. Some registered details
            require additional verification before
            they can be changed.

        </p>

    </section>


    {{-- Validation Errors --}}

    @if($errors->any())

        <div role="alert"
             class="rounded-xl border border-red-200
                    bg-red-50 p-4 text-sm text-red-700">

            <p class="font-semibold">

                Please review the following information:

            </p>

            <ul class="mt-2 list-disc space-y-1 pl-5">

                @foreach($errors->all() as $error)

                    <li>{{ $error }}</li>

                @endforeach

            </ul>

        </div>

    @endif


    {{-- Registered Identity --}}

    <section class="rounded-2xl border bg-white p-6">

        <div class="flex flex-wrap items-center
                    justify-between gap-3">

            <h3 class="font-bold text-slate-900">

                Registered Account Information

            </h3>

            <span class="rounded-full bg-slate-100
                         px-3 py-1 text-xs text-slate-600">

                Read Only

            </span>

        </div>

        <div class="mt-5 grid gap-5 sm:grid-cols-2">

            @foreach([
                'Full Name' => $customer->name,
                'Email Address' => $customer->email,
                'Phone Number' => $customer->phone,
                'Ghana Card Number' =>
                    $profile->masked_ghana_card_number,
            ] as $label => $value)

                <div>

                    <p class="mb-2 text-sm font-medium
                              text-slate-700">

                        {{ $label }}

                    </p>

                    <div class="break-all rounded-xl
                                border border-slate-200
                                bg-slate-50 p-3 text-sm
                                text-slate-600">

                        {{ $value ?: 'Not provided' }}

                    </div>

                </div>

            @endforeach

        </div>


        <div class="mt-5 rounded-xl bg-blue-50
                    p-4 text-sm text-blue-800">

            <p>

                Some registered information requires
                administrative approval before it can be changed.

            </p>

            <a href="{{ route('customer.corrections.create') }}"
               class="mt-3 inline-flex font-semibold underline">

                Request Profile Correction

            </a>

            <p class="mt-3 text-xs">

                For changes to your registered email,
                phone number or Ghana Card number,
                please contact customer support.

            </p>

        </div>


    </section>


    {{-- Editable Profile Form --}}

    <form method="POST"
          action="{{ route('customer.profile.update') }}"
          class="space-y-6">

        @csrf
        @method('PATCH')


        {{-- Personal Details --}}

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold text-slate-900">

                Personal Details

            </h3>

            <div class="mt-5 grid gap-5 sm:grid-cols-2">

                <div>

                    <label for="date_of_birth"
                           class="mb-2 block text-sm
                                  font-medium">

                        Date of Birth

                    </label>

                    @if($canEditIdentity)

                        <input type="date"
                               id="date_of_birth"
                               name="date_of_birth"
                               max="{{ today('Africa/Accra')
                                   ->subDay()->toDateString() }}"
                               value="{{ old(
                                   'date_of_birth',
                                   $profile->date_of_birth
                                       ?->format('Y-m-d')
                               ) }}"
                               class="w-full rounded-xl
                                      border-slate-300 p-3">

                    @else

                        <div class="rounded-xl
                                    border bg-slate-50
                                    p-3 text-sm text-slate-600">

                            {{ $profile->date_of_birth
                                ?->format('d M Y')
                                ?? 'Not provided' }}

                        </div>

                    @endif

                </div>


                <div>

                    <label for="gender"
                           class="mb-2 block text-sm
                                  font-medium">

                        Gender

                    </label>

                    @if($canEditIdentity)

                        <select id="gender"
                                name="gender"
                                class="w-full rounded-xl
                                       border-slate-300 p-3">

                            <option value="">

                                Select Gender

                            </option>

                            @foreach([
                                'male' => 'Male',
                                'female' => 'Female',
                                'prefer_not_to_say' =>
                                    'Prefer Not to Say',
                            ] as $value => $label)

                                <option value="{{ $value }}"
                                    @selected(
                                        old(
                                            'gender',
                                            $profile->gender
                                        ) === $value
                                    )>

                                    {{ $label }}

                                </option>

                            @endforeach

                        </select>

                    @else

                        <div class="rounded-xl
                                    border bg-slate-50
                                    p-3 text-sm text-slate-600">

                            {{ $profile->gender
                                ? ucwords(str_replace(
                                    '_',
                                    ' ',
                                    $profile->gender
                                ))
                                : 'Not provided' }}

                        </div>

                    @endif

                </div>


                <div class="sm:col-span-2">

                    <label for="occupation"
                           class="mb-2 block text-sm
                                  font-medium">

                        Occupation

                    </label>

                    <input type="text"
                           id="occupation"
                           name="occupation"
                           maxlength="150"
                           value="{{ old(
                               'occupation',
                               $profile->occupation
                           ) }}"
                           placeholder="Enter your occupation"
                           class="w-full rounded-xl
                                  border-slate-300 p-3">

                </div>

            </div>

        </section>


        {{-- Residential Information --}}

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold text-slate-900">

                Residential Information

            </h3>

            @unless($canEditIdentity)

                <p class="mt-2 text-sm text-slate-500">

                    Residential information is protected
                    during and after identity verification.

                </p>

            @endunless

            <div class="mt-5 grid gap-5 sm:grid-cols-2">

                <div class="sm:col-span-2">

                    <label for="residential_address"
                           class="mb-2 block text-sm
                                  font-medium">

                        Residential Address

                    </label>

                    @if($canEditIdentity)

                        <textarea id="residential_address"
                                  name="residential_address"
                                  rows="3"
                                  maxlength="1000"
                                  required
                                  class="w-full rounded-xl
                                         border-slate-300 p-3">{{ old(
                                      'residential_address',
                                      $profile->residential_address
                                  ) }}</textarea>

                    @else

                        <div class="whitespace-pre-line
                                    rounded-xl border
                                    bg-slate-50 p-3
                                    text-sm text-slate-600">{{ $profile->residential_address ?: 'Not provided' }}</div>

                    @endif

                </div>


                @foreach([
                    'digital_address' => 'GhanaPost GPS Address',
                    'city' => 'City / Town',
                ] as $field => $label)

                    <div>

                        <label for="{{ $field }}"
                               class="mb-2 block text-sm
                                      font-medium">

                            {{ $label }}

                        </label>

                        @if($canEditIdentity)

                            <input type="text"
                                   id="{{ $field }}"
                                   name="{{ $field }}"
                                   maxlength="100"
                                   @required($field === 'city')
                                   value="{{ old(
                                       $field,
                                       $profile->{$field}
                                   ) }}"
                                   class="w-full rounded-xl
                                          border-slate-300 p-3">

                        @else

                            <div class="rounded-xl border
                                        bg-slate-50 p-3
                                        text-sm text-slate-600">

                                {{ $profile->{$field}
                                    ?: 'Not provided' }}

                            </div>

                        @endif

                    </div>

                @endforeach


                <div class="sm:col-span-2">

                    <label for="region"
                           class="mb-2 block text-sm
                                  font-medium">

                        Region

                    </label>

                    @if($canEditIdentity)

                        <select id="region"
                                name="region"
                                required
                                class="w-full rounded-xl
                                       border-slate-300 p-3">

                            <option value="">

                                Select Region

                            </option>

                            @foreach($regions as $region)

                                <option value="{{ $region }}"
                                    @selected(
                                        old(
                                            'region',
                                            $profile->region
                                        ) === $region
                                    )>

                                    {{ $region }}

                                </option>

                            @endforeach

                        </select>

                    @else

                        <div class="rounded-xl border
                                    bg-slate-50 p-3
                                    text-sm text-slate-600">

                            {{ $profile->region
                                ?: 'Not provided' }}

                        </div>

                    @endif

                </div>

            </div>

        </section>


        {{-- Emergency Contact --}}

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold text-slate-900">

                Emergency Contact

            </h3>

            <p class="mt-2 text-sm text-slate-500">

                Provide someone we may contact in an
                emergency. This does not automatically
                appoint them as a savings beneficiary.

            </p>

            <div class="mt-5 grid gap-5 sm:grid-cols-2">

                <div>

                    <label for="emergency_contact_name"
                           class="mb-2 block text-sm
                                  font-medium">

                        Full Name

                    </label>

                    <input type="text"
                           id="emergency_contact_name"
                           name="emergency_contact_name"
                           maxlength="150"
                           value="{{ old(
                               'emergency_contact_name',
                               $profile->emergency_contact_name
                           ) }}"
                           class="w-full rounded-xl
                                  border-slate-300 p-3">

                </div>


                <div>

                    <label for="emergency_contact_phone"
                           class="mb-2 block text-sm
                                  font-medium">

                        Phone Number

                    </label>

                    <input type="tel"
                           id="emergency_contact_phone"
                           name="emergency_contact_phone"
                           maxlength="20"
                           placeholder="0241234567"
                           value="{{ old(
                               'emergency_contact_phone',
                               $profile->emergency_contact_phone
                           ) }}"
                           class="w-full rounded-xl
                                  border-slate-300 p-3">

                </div>

            </div>

        </section>


        {{-- Save Changes --}}

        <div class="flex flex-wrap items-center
                    justify-end gap-3">

            <a href="{{ route('customer.account.index') }}"
               class="rounded-xl border bg-white
                      px-5 py-3 text-sm font-semibold">

                Cancel

            </a>

            <button type="submit"
                    class="rounded-xl bg-emerald-600
                           px-6 py-3 text-sm font-semibold
                           text-white hover:bg-emerald-700">

                Save Changes

            </button>

        </div>

    </form>

</div>

@endsection
