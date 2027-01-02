@extends('layouts.admin')
@section('title', 'Assisted Identity Verification')
@section('page_heading', 'Assisted Identity Verification')
@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <a href="{{ route('admin.onboarding.show', $customer) }}" class="text-sm font-semibold text-emerald-800 hover:underline">&larr; Customer onboarding</a>
    <div>
        <h2 class="text-2xl font-bold tracking-tight">Customer KYC</h2>
        <p class="mt-1 text-sm text-slate-500">Capture identity documents for independent review.</p>
    </div>
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div><h3 class="text-lg font-semibold">{{ $customer->name }}</h3>
                <p class="break-all text-sm text-slate-500">{{ $customer->email }} · {{ $customer->phone }}</p></div>
            <span class="rounded-lg px-3 py-1.5 text-sm font-medium capitalize {{ $profile->kyc_status === 'verified' ? 'bg-emerald-50 text-emerald-800' : ($profile->kyc_status === 'rejected' ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-900') }}">{{ $profile->kyc_status }}</span>
        </div>
        @if($assisted)
            <p class="mt-3 text-sm text-slate-600">Latest submission recorded by EasySaveGH staff on {{ $assisted->authorization_recorded_at?->timezone('Africa/Accra')->format('d M Y H:i') }}.</p>
        @endif
        @if($profile->kyc_status === 'rejected')
            <p class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800">{{ $profile->kyc_rejection_reason ?? 'The prior submission was rejected. Submit a fresh set of documents.' }}</p>
        @endif
        @if($profile->kyc_status === 'pending')
            <p class="mt-3 text-sm text-amber-800">Awaiting independent review. The current submission cannot be replaced.</p>
        @elseif($profile->kyc_status === 'verified')
            <p class="mt-3 text-sm text-emerald-800">Identity verified. Use the existing profile correction process if information needs to change.</p>
        @endif
    </section>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><ul class="list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><p class="mt-2">For privacy, re-enter the card number and select the documents again.</p></div>
    @endif
    @if($canSubmit)
        <form method="POST" action="{{ route('admin.onboarding.kyc.store', $customer) }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold">Ghana Card details</h3>
                <label for="ghana_card_number" class="mt-4 block text-sm font-medium">Ghana Card number</label>
                <input id="ghana_card_number" name="ghana_card_number" required maxlength="15" autocomplete="off" placeholder="GHA-123456789-0" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-medium">Ghana Card — front
                        <input type="file" name="ghana_card_front" accept="image/jpeg,image/png" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2 text-sm">
                    </label>
                    <label class="block text-sm font-medium">Ghana Card — back
                        <input type="file" name="ghana_card_back" accept="image/jpeg,image/png" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2 text-sm">
                    </label>
                </div>
                <p class="mt-2 text-xs text-slate-500">Upload legible JPG or PNG images, up to 5 MB each. Images are stored privately.</p>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold">Customer authorization</h3>
                <p class="mt-2 text-sm text-slate-600">Show the customer EasySaveGH's privacy notice and explain the identity-verification process. Obtain a dated, signed authorization containing the following declaration and the customer's name. Do not sign for the customer.</p>
                <blockquote class="mt-3 rounded-lg border-l-4 border-emerald-600 bg-slate-50 p-4 text-sm leading-6 text-slate-700">
                    I confirm that my identity information and documents are accurate. I authorize EasySaveGH staff to submit these documents on my behalf, and consent to EasySaveGH processing my identity information for verification as described in its privacy notice.
                </blockquote>
                <label class="mt-4 block text-sm font-medium">Signed customer authorization (JPG or PNG, up to 5 MB)
                    <input type="file" name="kyc_authorization" accept="image/jpeg,image/png" required class="mt-1 block w-full rounded-lg border border-slate-300 p-2 text-sm">
                </label>
                <label class="mt-4 flex items-start gap-3 rounded-lg bg-amber-50 p-4 text-sm text-amber-900">
                    <input type="checkbox" name="consent" value="1" required class="mt-0.5 rounded text-emerald-700">
                    <span>I confirm that the customer authorized this submission after receiving the privacy notice, and that the attached signed authorization and identity images belong to the selected customer. I am recording the submission, not verifying their identity.</span>
                </label>
            </section>
            <div class="flex flex-wrap justify-end gap-3 rounded-xl border bg-white p-4">
                <a href="{{ route('admin.onboarding.show', $customer) }}" class="rounded-lg border px-4 py-2.5 text-sm font-semibold">Cancel</a>
                <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">Submit KYC for review</button>
            </div>
        </form>
    @elseif(in_array($profile->kyc_status, ['unverified','rejected'], true))
        <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">A profile correction is awaiting review. Complete it before submitting new KYC documents.</p>
    @endif
</div>
@endsection
