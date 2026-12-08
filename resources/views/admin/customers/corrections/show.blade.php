
@extends('layouts.admin')

@section('title', 'Review Profile Correction')
@section('page_heading', 'Review Profile Correction')

@section('content')

<div class="mx-auto max-w-5xl space-y-6">

    <a href="{{ route('admin.profile-corrections.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; Profile Corrections

    </a>

    @if($errors->any())

        <div class="rounded-xl bg-red-50
                    p-4 text-sm text-red-700">

            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach

        </div>

    @endif

    <section class="rounded-2xl border bg-white p-6">

        <div class="flex flex-wrap items-center
                    justify-between gap-4">

            <div>

                <h2 class="text-xl font-bold">

                    {{ $correction->user->name }}

                </h2>

                <p class="mt-1 text-sm text-slate-500">

                    {{ $correction->user->email }}

                </p>

            </div>

            <a href="{{ route(
                    'admin.customers.show',
                    $correction->user
                ) }}"
               class="rounded-lg border px-4 py-2
                      text-sm font-semibold">

                View Customer Account

            </a>

        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-3">

            <div>

                <p class="text-xs text-slate-500">
                    Correction Field
                </p>

                <p class="mt-1 font-semibold">

                    {{ $correction->field_label }}

                </p>

            </div>

            <div>

                <p class="text-xs text-slate-500">
                    Request Status
                </p>

                <p class="mt-1 font-semibold">

                    {{ $correction->status_label }}

                </p>

            </div>

            <div>

                <p class="text-xs text-slate-500">
                    Current KYC Status
                </p>

                <p class="mt-1 font-semibold">

                    {{ ucfirst(
                        $correction->customerProfile->kyc_status
                    ) }}

                </p>

            </div>

        </div>

    </section>

    <section class="grid gap-5 sm:grid-cols-2">

        <div class="rounded-2xl border bg-white p-6">

            <p class="text-sm text-slate-500">
                Original Information
            </p>

            <p class="mt-3 whitespace-pre-wrap
                      break-words text-lg font-semibold">{{ $correction->current_value ?? 'Not provided' }}</p>

        </div>

        <div class="rounded-2xl border
                    border-emerald-200 bg-emerald-50 p-6">

            <p class="text-sm text-emerald-700">
                Proposed Information
            </p>

            <p class="mt-3 whitespace-pre-wrap
                      break-words text-lg font-semibold">{{ $correction->proposed_value }}</p>

        </div>

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">
            Customer's Reason
        </h3>

        <p class="mt-3 whitespace-pre-wrap
                  break-words text-sm text-slate-600">{{ $correction->reason }}</p>

        <p class="mt-4 break-all text-xs text-slate-400">

            Reference: {{ $correction->reference }}

        </p>

    </section>

    @if($correction->isPending())

        @can('profile-corrections.review')

            <form method="POST"
                  action="{{ route(
                      'admin.profile-corrections.review',
                      $correction
                  ) }}"
                  x-data="{ decision: '' }"
                  class="space-y-5 rounded-2xl
                         border bg-white p-6">

                @csrf
                @method('PATCH')

                <h3 class="text-lg font-bold">
                    Administrative Decision
                </h3>

                <div class="rounded-xl bg-amber-50
                            p-4 text-sm text-amber-800">

                    Approval will update the customer's
                    registered information and reset KYC
                    to unverified.

                    Confirm the supporting evidence through
                    the approved identity review process
                    before proceeding.

                </div>

                <div>

                    <label for="decision"
                           class="mb-2 block text-sm font-semibold">

                        Decision

                    </label>

                    <select name="decision"
                            id="decision"
                            x-model="decision"
                            required
                            class="w-full rounded-xl
                                   border-slate-300">

                        <option value="">
                            Select Decision
                        </option>

                        <option value="approved">
                            Approve Correction
                        </option>

                        <option value="rejected">
                            Reject Correction
                        </option>

                    </select>

                </div>

                <div>

                    <label for="notes"
                           class="mb-2 block text-sm font-semibold">

                        Review Notes

                    </label>

                    <textarea name="notes"
                              id="notes"
                              rows="4"
                              minlength="20"
                              maxlength="2000"
                              required
                              placeholder="Record your findings and supporting evidence reference. These notes will be visible to the customer."
                              class="w-full rounded-xl
                                     border-slate-300">{{ old('notes') }}</textarea>

                </div>

                <label class="flex items-start gap-3 text-sm">

                    <input type="checkbox"
                           name="confirm_review"
                           value="1"
                           required
                           class="mt-1 rounded text-emerald-600">

                    <span>

                        I confirm that I have reviewed
                        this request and the relevant
                        supporting information.

                    </span>

                </label>

                <button type="submit"
                        :disabled="!decision"
                        :class="decision === 'rejected'
                            ? 'bg-red-600'
                            : 'bg-emerald-600'"
                        class="w-full rounded-xl px-5 py-3
                               font-semibold text-white
                               disabled:opacity-50">

                    Record Decision

                </button>

            </form>

        @endcan

    @else

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">
                Review Completed
            </h3>

            <dl class="mt-4 space-y-3 text-sm">

                <div>

                    <dt class="text-slate-500">
                        Reviewed By
                    </dt>

                    <dd class="font-semibold">

                        {{ $correction->reviewer?->name }}

                    </dd>

                </div>

                <div>

                    <dt class="text-slate-500">
                        Reviewed At
                    </dt>

                    <dd>

                        {{ $correction->reviewed_at
                            ?->format('d M Y, H:i') }}

                    </dd>

                </div>

                <div>

                    <dt class="text-slate-500">
                        Review Notes
                    </dt>

                    <dd class="whitespace-pre-wrap
                               break-words">{{ $correction->review_notes }}</dd>

                </div>

            </dl>

        </section>

    @endif

</div>

@endsection
