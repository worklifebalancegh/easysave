
@extends('layouts.admin')

@section('title', 'Payout Account Verification')
@section('page_heading', 'Payout Account Verification')

@section('content')

<div class="mx-auto max-w-5xl space-y-6">

    <a href="{{ route('admin.payout-accounts.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; Payout Accounts

    </a>

    @if($errors->any())

        <div class="rounded-xl bg-red-50 p-4
                    text-sm text-red-700">

            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach

        </div>

    @endif

    <div class="grid gap-5 lg:grid-cols-2">

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">
                Customer Information
            </h3>

            <dl class="mt-5 space-y-4 text-sm">

                <div>

                    <dt class="text-slate-500">
                        Registered Customer
                    </dt>

                    <dd class="font-semibold">
                        {{ $account->user->name }}
                    </dd>

                </div>

                <div>

                    <dt class="text-slate-500">Email</dt>

                    <dd>{{ $account->user->email }}</dd>

                </div>

                <div>

                    <dt class="text-slate-500">
                        Account Status
                    </dt>

                    <dd>
                        {{ ucfirst(
                            $account->user->account_status
                        ) }}
                    </dd>

                </div>

                <div>

                    <dt class="text-slate-500">KYC Status</dt>

                    <dd>

                        {{ ucfirst(
                            $account->user
                                ->customerProfile?->kyc_status
                                ?? 'unavailable'
                        ) }}

                    </dd>

                </div>

            </dl>

            @can('customers.view')

                <a href="{{ route(
                        'admin.customers.show',
                        $account->user
                    ) }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="mt-5 inline-block text-sm
                          font-semibold text-emerald-700">

                    Review Customer Profile & KYC

                </a>

            @endcan

        </section>

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">
                Registered Payout Account
            </h3>

            <dl class="mt-5 space-y-4 text-sm">

                <div>

                    <dt class="text-slate-500">
                        Financial Institution
                    </dt>

                    <dd class="font-semibold">

                        {{ $account->provider_name }}

                    </dd>

                </div>

                <div>

                    <dt class="text-slate-500">
                        Account Holder Name
                    </dt>

                    <dd class="font-semibold">

                        {{ $account->account_holder_name }}

                    </dd>

                </div>

                <div>

                    <dt class="text-slate-500">
                        Account Number
                    </dt>

                    <dd class="text-xl font-bold">

                        {{ $account->account_identifier }}

                    </dd>

                </div>

                @if($account->branch_name)

                    <div>

                        <dt class="text-slate-500">Branch</dt>

                        <dd>{{ $account->branch_name }}</dd>

                    </div>

                @endif

                <div>

                    <dt class="text-slate-500">Status</dt>

                    <dd>{{ $account->status->label() }}</dd>

                </div>

            </dl>

        </section>

    </div>

    @if($account->status->canBeReviewed())

        <form method="POST"
              action="{{ route(
                  'admin.payout-accounts.review',
                  $account
              ) }}"
              x-data="{ decision: '' }"
              class="space-y-5 rounded-2xl
                     border bg-white p-6">

            @csrf

            <h3 class="font-bold">
                Account Verification Decision
            </h3>

            <div class="rounded-xl bg-amber-50 p-4
                        text-sm leading-6 text-amber-800">

                Independently confirm the account number
                and account holder with an authorized
                financial institution or provider.

                The customer's submitted account name
                alone is not sufficient evidence.

            </div>

            <div>

                <label class="mb-2 block text-sm font-semibold">
                    Decision
                </label>

                <select name="decision"
                        x-model="decision"
                        required
                        class="w-full rounded-xl border-slate-300">

                    <option value="">Select Decision</option>

                    <option value="verified">
                        Verify Account
                    </option>

                    <option value="rejected">
                        Reject Account
                    </option>

                </select>

            </div>

            <div x-show="decision === 'verified'"
                 class="space-y-5">

                <div>

                    <label class="mb-2 block text-sm font-semibold">
                        Verification Method
                    </label>

                    <select name="verification_method"
                            :required="decision === 'verified'"
                            :disabled="decision !== 'verified'"
                            class="w-full rounded-xl border-slate-300">

                        <option value="">Select Method</option>

                        @foreach($verificationMethods as $key => $label)

                            @if(
                                $key === 'provider_name_enquiry'

                                || (
                                    $account->account_type === 'bank'

                                    && $key ===
                                        'bank_ownership_confirmation'
                                )

                                || (
                                    $account->account_type === 'mobile_money'

                                    && $key ===
                                        'provider_ownership_confirmation'
                                )
                            )

                                <option value="{{ $key }}">

                                    {{ $label }}

                                </option>

                            @endif

                        @endforeach

                    </select>

                </div>

                <div>

                    <label class="mb-2 block text-sm font-semibold">
                        Evidence Reference
                    </label>

                    <input type="text"
                           name="evidence_reference"
                           maxlength="500"
                           :required="decision === 'verified'"
                           :disabled="decision !== 'verified'"
                           placeholder="Provider enquiry or confirmation reference"
                           class="w-full rounded-xl border-slate-300">

                </div>

                <label class="flex items-start gap-3 text-sm">

                    <input type="checkbox"
                           name="confirm_ownership"
                           value="1"
                           :required="decision === 'verified'"
                           :disabled="decision !== 'verified'"
                           class="mt-1 rounded">

                    <span>

                        I have independently confirmed that
                        this account belongs to the verified
                        EasySaveGH customer.

                    </span>

                </label>

            </div>

            <div>

                <label class="mb-2 block text-sm font-semibold">
                    Review Notes
                </label>

                <textarea name="notes"
                          rows="4"
                          minlength="20"
                          maxlength="2000"
                          required
                          placeholder="Describe the verification result or rejection reason."
                          class="w-full rounded-xl border-slate-300">
                </textarea>

            </div>

            <button type="submit"
                    :disabled="!decision"
                    :class="decision === 'rejected'
                        ? 'bg-red-600'
                        : 'bg-emerald-600'"
                    class="rounded-xl px-6 py-3
                           font-semibold text-white
                           disabled:opacity-50">

                Submit Verification Decision

            </button>

        </form>

    @elseif($account->review)

        <section class="space-y-4 rounded-2xl
                        border bg-white p-6">

            <h3 class="font-bold">
                Verification History
            </h3>

            <dl class="grid gap-4 text-sm sm:grid-cols-2">

                <div>

                    <dt class="text-slate-500">Decision</dt>

                    <dd class="font-semibold">

                        {{ ucfirst($account->review->decision) }}

                    </dd>

                </div>

                <div>

                    <dt class="text-slate-500">Reviewed By</dt>

                    <dd>{{ $account->review->reviewer->name }}</dd>

                </div>

                <div>

                    <dt class="text-slate-500">Review Date</dt>

                    <dd>

                        {{ $account->review->created_at
                            ->format('d M Y, H:i') }}

                    </dd>

                </div>

                <div>

                    <dt class="text-slate-500">
                        Verification Method
                    </dt>

                    <dd>

                        {{ config(
                            'payouts.verification_methods.'
                                . $account->review->verification_method,
                            'Not applicable'
                        ) }}

                    </dd>

                </div>

                <div class="sm:col-span-2">

                    <dt class="text-slate-500">
                        Evidence Reference
                    </dt>

                    <dd class="break-all">

                        {{ $account->review->evidence_reference
                            ?? 'Not applicable' }}

                    </dd>

                </div>

                <div class="sm:col-span-2">

                    <dt class="text-slate-500">Review Notes</dt>

                    <dd>{{ $account->review->notes }}</dd>

                </div>

            </dl>

        </section>

    @endif

</div>

@endsection
