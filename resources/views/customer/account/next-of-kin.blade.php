
@extends('layouts.customer')

@section('title', 'Next of Kin')
@section('page_heading', 'Next of Kin')

@section('dashboard-content')

<div class="mx-auto max-w-3xl space-y-6">

    <a href="{{ route('customer.account.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Account

    </a>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="text-xl font-bold">
            Next of Kin Information
        </h2>

        <p class="mt-2 text-sm leading-6 text-slate-500">

            Provide the details of a trusted person
            whom EasySaveGH may contact when necessary.

        </p>

        @if($profile->hasNextOfKin())

            <p class="mt-3 text-sm font-semibold text-emerald-700">
                Next of Kin Registered
            </p>

        @endif

    </section>

    @if(session('success'))

        <div class="rounded-xl bg-emerald-50 p-4
                    text-sm text-emerald-700">

            {{ session('success') }}

        </div>

    @endif

    @if($errors->any())

        <div class="rounded-xl bg-red-50 p-4
                    text-sm text-red-700">

            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach

        </div>

    @endif

    <form method="POST"
          action="{{ route('customer.next-of-kin.update') }}"
          class="space-y-5 rounded-2xl border bg-white p-6">

        @csrf
        @method('PATCH')

        <div>

            <label class="mb-2 block text-sm font-semibold">
                Full Name
            </label>

            <input type="text"
                   name="full_name"
                   value="{{ old(
                       'full_name',
                       $profile->emergency_contact_name
                   ) }}"
                   maxlength="150"
                   required
                   class="w-full rounded-xl border-slate-300">

        </div>

        <div>

            <label class="mb-2 block text-sm font-semibold">
                Relationship
            </label>

            <select name="relationship"
                    required
                    class="w-full rounded-xl border-slate-300">

                <option value="">Select Relationship</option>

                @foreach($relationships as $value => $label)

                    <option value="{{ $value }}"
                        @selected(old(
                            'relationship',
                            $profile->next_of_kin_relationship
                        ) === $value)>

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
                   name="phone_number"
                   value="{{ old(
                       'phone_number',
                       $profile->emergency_contact_phone
                   ) }}"
                   placeholder="024XXXXXXX"
                   required
                   class="w-full rounded-xl border-slate-300">

        </div>

        <div>

            <label class="mb-2 block text-sm font-semibold">
                Residential Address (Optional)
            </label>

            <textarea name="address"
                      rows="3"
                      maxlength="500"
                      class="w-full rounded-xl border-slate-300">{{ old('address', $profile->next_of_kin_address) }}</textarea>

        </div>

        <div class="rounded-xl bg-blue-50 p-4
                    text-sm text-blue-800">

            Registering a next of kin does not automatically
            give that person access to your account or
            entitlement to your savings.

        </div>

        <label class="flex items-start gap-3 text-sm">

            <input type="checkbox"
                   name="confirm"
                   value="1"
                   required
                   class="mt-1 rounded text-emerald-600">

            <span>

                I confirm that this information is accurate
                and that I am permitted to provide it.

            </span>

        </label>

        <button type="submit"
                class="w-full rounded-xl bg-emerald-600
                       px-5 py-3 font-semibold text-white">

            Save Next of Kin

        </button>

        @if($profile->next_of_kin_updated_at)

            <p class="text-center text-xs text-slate-500">

                Last updated:
                {{ $profile->next_of_kin_updated_at
                    ->format('d M Y, H:i') }}

            </p>

        @endif

    </form>

</div>

@endsection
