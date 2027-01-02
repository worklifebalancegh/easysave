
@extends('layouts.customer')

@section('title', 'Identity Verification')
@section('page_heading', 'Identity Verification')

@section('dashboard-content')

<div class="mx-auto max-w-3xl space-y-6">


@php

    $pendingCorrection = $profile
        ->correctionRequests()
        ->where('status', 'pending')
        ->first();

    $latestApprovedCorrection = $profile
        ->correctionRequests()
        ->where('status', 'approved')
        ->latest('applied_at')
        ->first();

@endphp

@if($pendingCorrection)

    <div class="mb-6 rounded-xl border
                border-amber-200 bg-amber-50
                p-5 text-sm text-amber-800">

        <h3 class="font-bold">
            Profile Correction Under Review
        </h3>

        <p class="mt-2">

            Please wait until your correction request
            has been reviewed before submitting
            identity verification documents.

        </p>

        <a href="{{ route('customer.corrections.index') }}"
           class="mt-3 inline-block font-semibold underline">

            View Correction Request

        </a>

    </div>

@elseif(
    $profile->kyc_status === 'unverified'
    && $latestApprovedCorrection
)

    <div class="mb-6 rounded-xl border
                border-blue-200 bg-blue-50
                p-5 text-sm text-blue-800">

        <h3 class="font-bold">
            Identity Reverification Required
        </h3>

        <p class="mt-2">

            Your approved profile correction has been
            applied successfully.

            Please complete identity verification
            again to restore access to eligible
            savings services.

        </p>

    </div>

@endif


    <div>
        <h2 class="text-2xl font-bold text-gray-900">
            Verify Your Identity
        </h2>
        <p class="mt-2 text-sm text-gray-500">
            Submit your Ghana Card details for review by EasySaveGH.
        </p>
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white p-6">

        <p class="text-sm text-gray-500">Current KYC Status</p>

        <p class="mt-2 text-xl font-bold capitalize text-gray-900">
            {{ $profile->kyc_status }}
        </p>

        @if($assisted)
            <p class="mt-3 text-sm text-slate-600">This identity submission was recorded on your behalf by EasySaveGH staff. If you do not recognize it, contact EasySaveGH support.</p>
        @endif

        @if($profile->kyc_status === 'rejected')
            <div class="mt-4 rounded-xl bg-red-50 p-4 text-sm text-red-700">
                {{ $profile->kyc_rejection_reason ?? 'Your submission was not accepted.' }}
            </div>
        @endif

        @if($profile->kyc_status === 'pending')
            <p class="mt-4 text-sm text-amber-700">
                Your submission is currently awaiting review.
            </p>
        @elseif($profile->kyc_status === 'verified')
            <p class="mt-4 text-sm text-emerald-700">
                Your identity verification has been approved.
            </p>
        @endif
    </div>

    @if(in_array($profile->kyc_status, ['unverified', 'rejected']))

      @unless($pendingCorrection)
        <form
            method="POST"
            action="{{ route('customer.kyc.store') }}"
            enctype="multipart/form-data"
            class="space-y-6 rounded-2xl border border-gray-200 bg-white p-6"
        >
            @csrf

            @if($errors->any())
                <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div>
                <label for="ghana_card_number" class="mb-2 block text-sm font-semibold">
                    Ghana Card Number
                </label>

                <input
                    id="ghana_card_number"
                    type="text"
                    name="ghana_card_number"
                    placeholder="GHA-123456789-0"
                    autocomplete="off"
                    required
                    class="w-full rounded-xl border border-gray-300 px-4 py-3 text-sm"
                >
            </div>

            <div>
                <label for="ghana_card_front" class="mb-2 block text-sm font-semibold">
                    Ghana Card — Front
                </label>

                <input
                    id="ghana_card_front"
                    type="file"
                    name="ghana_card_front"
                    accept="image/jpeg,image/png"
                    required
                    class="block w-full rounded-xl border border-gray-300 p-3 text-sm"
                >
            </div>

            <div>
                <label for="ghana_card_back" class="mb-2 block text-sm font-semibold">
                    Ghana Card — Back
                </label>

                <input
                    id="ghana_card_back"
                    type="file"
                    name="ghana_card_back"
                    accept="image/jpeg,image/png"
                    required
                    class="block w-full rounded-xl border border-gray-300 p-3 text-sm"
                >
            </div>

            <label class="flex items-start gap-3 text-sm text-gray-600">
                <input
                    type="checkbox"
                    name="consent"
                    value="1"
                    required
                    class="mt-1"
                >
                <span>
                    I confirm that the information is accurate and consent
                    to EasySaveGH processing my identity information for
                    verification, as described in its privacy notice.
                </span>
            </label>


            <button
                type="submit"
                class="w-full rounded-xl bg-emerald-600 px-5 py-3 font-semibold text-white hover:bg-emerald-700"
            >
                Submit for Verification
            </button>

        </form>
      @endunless

    @endif

</div>

@endsection
