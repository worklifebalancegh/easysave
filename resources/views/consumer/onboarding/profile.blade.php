
@extends('layouts.app')

@section('title', 'Complete Your Profile | EasySaveGH')

@section('content')

<div
    class="min-h-screen bg-slate-50 px-4 py-10 sm:px-6 lg:px-8"
    x-data="{
        showEmergency: false,
        regions: [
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
            'Western North'
        ]
    }"
>
    <div class="mx-auto max-w-3xl">

        {{-- Brand --}}
        <div class="mb-8 text-center">
            <a href="{{ url('/') }}" class="inline-flex items-center gap-2">
                <span class="text-2xl font-extrabold tracking-tight text-emerald-700">
                    EasySaveGH
                </span>
            </a>

            <p class="mt-2 text-sm text-slate-500">
                Secure savings. Better financial habits.
            </p>
        </div>

        {{-- Progress indicator --}}
        <div class="mb-6">
            <div class="flex items-center justify-between text-sm">
                <span class="font-semibold text-emerald-700">
                    Account setup
                </span>

                <span class="text-slate-500">
                    Step 2 of 2
                </span>
            </div>

            <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200">
                <div class="h-full w-2/3 rounded-full bg-emerald-600"></div>
            </div>
        </div>

        {{-- Main card --}}
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

            <div class="border-b border-slate-100 px-6 py-7 sm:px-8">
                <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        class="h-6 w-6"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="1.8"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM4 21a8 8 0 0116 0"
                        />
                    </svg>
                </div>

                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Welcome, {{ auth()->user()->name }}!
                </h1>

                <p class="mt-2 text-sm leading-6 text-slate-500">
                    Let's get your profile ready. Please provide a few details
                    so we can personalise your EasySaveGH experience.
                </p>
            </div>

            <form
                method="POST"
                action="{{ route('onboarding.profile.store') }}"
                class="space-y-8 px-6 py-7 sm:px-8"
            >
                @csrf

                {{-- General error message --}}
                @if ($errors->any())
                    <div class="rounded-xl border border-red-200 bg-red-50 p-4">
                        <p class="text-sm font-semibold text-red-800">
                            Please review the information below.
                        </p>

                        <ul class="mt-2 list-inside list-disc text-sm text-red-700">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Personal information --}}
                <section>
                    <div class="mb-5">
                        <h2 class="text-base font-bold text-slate-900">
                            Personal information
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            Tell us a little about yourself.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                        {{-- Full name --}}
                        <div class="sm:col-span-2">
                            <label class="mb-2 block text-sm font-medium text-slate-700">
                                Full name
                            </label>

                            <input
                                type="text"
                                value="{{ auth()->user()->name }}"
                                disabled
                                class="w-full rounded-xl border border-slate-200 bg-slate-100 px-4 py-3 text-sm text-slate-500"
                            />

                            <p class="mt-1 text-xs text-slate-400">
                                This is the name associated with your account.
                            </p>
                        </div>

                        {{-- Date of birth --}}
                        <div>
                            <label for="date_of_birth" class="mb-2 block text-sm font-medium text-slate-700">
                                Date of birth
                            </label>

                            <input
                                type="date"
                                id="date_of_birth"
                                name="date_of_birth"
                                max="{{ now()->toDateString() }}"
                                value="{{ old('date_of_birth') }}"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('date_of_birth') border-red-500 @enderror"
                            />

                            @error('date_of_birth')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Gender --}}
                        <div>
                            <label for="gender" class="mb-2 block text-sm font-medium text-slate-700">
                                Gender
                            </label>

                            <select
                                id="gender"
                                name="gender"
                                class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('gender') border-red-500 @enderror"
                            >
                                <option value="">Select gender</option>
                                <option value="male" @selected(old('gender') === 'male')>Male</option>
                                <option value="female" @selected(old('gender') === 'female')>Female</option>
                                <option value="prefer_not_to_say" @selected(old('gender') === 'prefer_not_to_say')>
                                    Prefer not to say
                                </option>
                            </select>

                            @error('gender')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Occupation --}}
                        <div class="sm:col-span-2">
                            <label for="occupation" class="mb-2 block text-sm font-medium text-slate-700">
                                Occupation
                                <span class="font-normal text-slate-400">(Optional)</span>
                            </label>

                            <input
                                type="text"
                                id="occupation"
                                name="occupation"
                                value="{{ old('occupation') }}"
                                placeholder="e.g. Teacher, Trader, Software Developer"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('occupation') border-red-500 @enderror"
                            />

                            @error('occupation')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                    </div>
                </section>

                <div class="border-t border-slate-100"></div>

                {{-- Residential information --}}
                <section>
                    <div class="mb-5">
                        <h2 class="text-base font-bold text-slate-900">
                            Residential information
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            Where can we reach you if necessary?
                        </p>
                    </div>

                    <div class="space-y-5">

                        {{-- Residential address --}}
                        <div>
                            <label for="residential_address" class="mb-2 block text-sm font-medium text-slate-700">
                                Residential address <span class="text-red-500">*</span>
                            </label>

                            <textarea
                                id="residential_address"
                                name="residential_address"
                                rows="3"
                                required
                                placeholder="Enter your house number, street name or area"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('residential_address') border-red-500 @enderror"
                            >{{ old('residential_address') }}</textarea>

                            @error('residential_address')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                            {{-- Digital address --}}
                            <div>
                                <label for="digital_address" class="mb-2 block text-sm font-medium text-slate-700">
                                    GhanaPost GPS address
                                    <span class="font-normal text-slate-400">(Optional)</span>
                                </label>

                                <input
                                    type="text"
                                    id="digital_address"
                                    name="digital_address"
                                    value="{{ old('digital_address') }}"
                                    placeholder="e.g. GA-123-4567"
                                    class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('digital_address') border-red-500 @enderror"
                                />

                                @error('digital_address')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- City --}}
                            <div>
                                <label for="city" class="mb-2 block text-sm font-medium text-slate-700">
                                    City / Town <span class="text-red-500">*</span>
                                </label>

                                <input
                                    type="text"
                                    id="city"
                                    name="city"
                                    value="{{ old('city') }}"
                                    required
                                    placeholder="e.g. Accra"
                                    class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('city') border-red-500 @enderror"
                                />

                                @error('city')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Region --}}
                            <div class="sm:col-span-2">
                                <label for="region" class="mb-2 block text-sm font-medium text-slate-700">
                                    Region <span class="text-red-500">*</span>
                                </label>

                                <select
                                    id="region"
                                    name="region"
                                    required
                                    class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('region') border-red-500 @enderror"
                                >
                                    <option value="">Select your region</option>

                                    <template x-for="region in regions" :key="region">
                                        <option
                                            :value="region"
                                            x-text="region"
                                            :selected="region === @js(old('region'))"
                                        ></option>
                                    </template>
                                </select>

                                @error('region')
                                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                @enderror
                            </div>

                        </div>
                    </div>
                </section>

                <div class="border-t border-slate-100"></div>

                {{-- Emergency contact --}}
                <section>
                    <button
                        type="button"
                        @click="showEmergency = !showEmergency"
                        class="flex w-full items-center justify-between text-left"
                    >
                        <div>
                            <h2 class="text-base font-bold text-slate-900">
                                Emergency contact
                            </h2>

                            <p class="mt-1 text-sm text-slate-500">
                                Add someone we can contact if necessary.
                            </p>
                        </div>

                        <span
                            class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600"
                            x-text="showEmergency ? 'Hide' : 'Add details'"
                        ></span>
                    </button>

                    <div
                        x-show="showEmergency || @js($errors->has('emergency_contact_name') || $errors->has('emergency_contact_phone'))"
                        x-transition
                        class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2"
                    >
                        <div>
                            <label for="emergency_contact_name" class="mb-2 block text-sm font-medium text-slate-700">
                                Contact person's name
                            </label>

                            <input
                                type="text"
                                id="emergency_contact_name"
                                name="emergency_contact_name"
                                value="{{ old('emergency_contact_name') }}"
                                placeholder="Full name"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('emergency_contact_name') border-red-500 @enderror"
                            />

                            @error('emergency_contact_name')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="emergency_contact_phone" class="mb-2 block text-sm font-medium text-slate-700">
                                Contact person's phone
                            </label>

                            <input
                                type="tel"
                                id="emergency_contact_phone"
                                name="emergency_contact_phone"
                                value="{{ old('emergency_contact_phone') }}"
                                placeholder="e.g. 0240000000"
                                class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm outline-none transition focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 @error('emergency_contact_phone') border-red-500 @enderror"
                            />

                            @error('emergency_contact_phone')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                {{-- Privacy note --}}
                <div class="rounded-xl bg-slate-50 p-4">
                    <div class="flex gap-3">
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"
                            />
                        </svg>

                        <div>
                            <p class="text-sm font-semibold text-slate-800">
                                Your information is protected.
                            </p>

                            <p class="mt-1 text-xs leading-5 text-slate-500">
                                Your personal information is used to manage your account
                                and support our customer verification processes.
                                Please refer to our Privacy Policy for more information.
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Submit --}}
                <div class="space-y-4">
                    <button
                        type="submit"
                        class="flex w-full items-center justify-center rounded-xl bg-emerald-600 px-6 py-3.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2"
                    >
                        Complete My Profile
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            class="ml-2 h-4 w-4"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-7-7l7 7-7 7"/>
                        </svg>
                    </button>

                    <p class="text-center text-xs text-slate-400">
                        By continuing, you agree to EasySaveGH's
                        <a href="#" class="font-medium text-emerald-700 hover:underline">
                            Terms of Service
                        </a>
                        and
                        <a href="#" class="font-medium text-emerald-700 hover:underline">
                            Privacy Policy
                        </a>.
                    </p>
                </div>

            </form>
        </div>

        <p class="mt-6 text-center text-xs text-slate-400">
            Need assistance? Contact EasySaveGH customer support.
        </p>

    </div>
</div>

@endsection
