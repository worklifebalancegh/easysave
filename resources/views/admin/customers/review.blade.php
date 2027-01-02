
@extends('layouts.admin')

@section('title', 'Customer Review')
@section('page_heading', 'Customer Details')

@section('content')

<a href="{{ route('admin.customers.show', $customer) }}"
   class="text-sm font-semibold text-emerald-700">

    &larr; Back to Customer Profile

</a>

<div class="grid gap-6 lg:grid-cols-3">

    <div class="space-y-6 lg:col-span-2">

        <section class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-bold">Personal Information</h2>

            <dl class="mt-5 grid gap-5 sm:grid-cols-2">
                @foreach([
                    'Full Name' => $customer->name,
                    'Email Address' => $customer->email,
                    'Occupation' => $customer->customerProfile?->occupation,
                    'City' => $customer->customerProfile?->city,
                    'Region' => $customer->customerProfile?->region,
                    'Digital Address' => $customer->customerProfile?->digital_address,
                ] as $label => $value)
                    <div>
                        <dt class="text-xs font-medium uppercase text-slate-500">
                            {{ $label }}
                        </dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900">
                            {{ $value ?: 'Not provided' }}
                        </dd>
                    </div>
                @endforeach
            </dl>





        </section>

        <section>
          @can('customer-beneficiaries.view')

              <a href="{{ route(
                      'admin.customers.beneficiaries.index',
                      $customer
                  ) }}"
                 class="inline-flex items-center rounded-xl
                        border px-4 py-3 text-sm font-semibold
                        text-slate-700 hover:bg-slate-50">

                  Next of Kin &amp; Beneficiaries

              </a>

          @endcan


          @can('customer-payout-accounts.view')

              <a href="{{ route(
                      'admin.payout-accounts.index',
                      [
                          'customer_id' => $customer->id,
                          'status' => 'verified',
                      ]
                  ) }}"
                 class="inline-flex items-center rounded-xl
                        border px-4 py-3 text-sm font-semibold
                        text-slate-700">

                  Customer Payout Accounts

              </a>

           @endcan

        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-bold">Verification Information</h2>

            <dl class="mt-5 space-y-4 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">KYC Status</dt>
                    <dd class="font-semibold capitalize">
                        {{ $customer->customerProfile?->kyc_status ?? 'Unverified' }}
                    </dd>
                </div>

                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Submitted At</dt>
                    <dd>
                        {{ $customer->customerProfile?->kyc_submitted_at?->format('d M Y H:i') ?? 'Not submitted' }}
                    </dd>
                </div>

                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Verified At</dt>
                    <dd>
                        {{ $customer->customerProfile?->kyc_verified_at?->format('d M Y H:i') ?? 'Not verified' }}
                    </dd>
                </div>
            </dl>

            <p class="mt-5 text-sm text-slate-500">Review pending identity submissions in the KYC document review section.</p>
        </section>

    </div>

    <div class="space-y-6">

        <section class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="font-bold">Account Approval</h2>

            <p class="mt-2 text-sm text-slate-500">
                Current status:
                <strong class="capitalize">{{ $customer->account_status }}</strong>
            </p>

            @if($customer->account_status === 'pending')
              @can('customers.approve')
                <form
                    method="POST"
                    action="{{ route('admin.customers.approve', $customer) }}"
                    class="mt-5"
                    onsubmit="return confirm('Approve this customer account?')"
                >
                    @csrf
                    @method('PATCH')

                    <button
                        type="submit"
                        class="w-full rounded-xl bg-emerald-600 px-5 py-3 text-sm font-semibold text-white hover:bg-emerald-700"
                    >
                        Approve Account
                    </button>
                </form>
               @endcan
            @else
                <p class="mt-4 text-sm text-slate-500">
                    This account is not awaiting initial approval.
                </p>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6">
            <h2 class="font-bold">Account Information</h2>

            <dl class="mt-4 space-y-4 text-sm">
                <div>
                    <dt class="text-slate-500">Customer ID</dt>
                    <dd class="font-semibold">{{ $customer->id }}</dd>
                </div>

                <div>
                    <dt class="text-slate-500">Registered</dt>
                    <dd>{{ $customer->created_at->format('d M Y H:i') }}</dd>
                </div>

                <div>
                    <dt class="text-slate-500">Approved At</dt>
                    <dd>
                        {{ $customer->account_approved_at?->format('d M Y H:i') ?? 'Not approved' }}
                    </dd>
                </div>
            </dl>
        </section>


        <section class="rounded-2xl border border-slate-200 bg-white p-6">

            <h2 class="text-lg font-bold text-slate-900">
                KYC Document Review
            </h2>

            <p class="mt-2 text-sm text-slate-500">
                Review the customer's latest identity submission.
            </p>

            @if($profile && $profile->kyc_status === 'pending')

              @can('kyc.documents.view')
                @if($assistedKyc)
                    <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <p class="font-semibold">Staff-assisted KYC</p>
                        <p class="mt-1">Recorded by {{ $assistedKyc->recorder?->name ?? 'Officer #' . $assistedKyc->recorded_by }}.</p>
                        <p class="mt-1 text-xs">Authorization recorded {{ $assistedKyc->authorization_recorded_at?->timezone('Africa/Accra')->format('d M Y H:i') }}. Review the signed authorization along with both Ghana Card images.</p>
                    </div>
                @else
                    <p class="mt-3 text-xs text-slate-500">Customer self-service or legacy submission.</p>
                @endif
                @can('kyc.review')
                    <div class="mt-4 rounded-xl bg-slate-50 p-4">
                        <p class="text-xs text-slate-500">Submitted Ghana Card number (confidential)</p>
                        <p class="mt-1 break-all text-sm font-semibold">{{ $profile->ghana_card_number ?? 'Not provided' }}</p>
                    </div>
                @endcan
                <div class="mt-5 grid gap-3 sm:grid-cols-2">

                    @foreach($documents as $document)

                        <a
                            href="{{ route('admin.kyc.documents.show', $document) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-xl border border-slate-200 p-4 hover:border-emerald-400"
                        >
                            <p class="font-semibold capitalize">
                                {{ str_replace('_', ' ', $document->document_type) }}
                            </p>

                            <p class="mt-2 text-xs text-emerald-700">
                                View Document
                            </p>
                        </a>

                    @endforeach

                  </div>

                 @endcan

                @can('kyc.review')
                    @if($assistedKyc && (int) $assistedKyc->recorded_by === (int) auth()->id())
                        <p class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">You recorded this submission. A different authorized officer must review it.</p>
                    @else
                    <div class="mt-6 grid gap-5 md:grid-cols-2">

                      @if(
                              auth()->user()->can('kyc.review')
                              && auth()->user()->can('kyc.documents.view')
                          )
                        <form
                            method="POST"
                            action="{{ route('admin.customers.kyc.update', $customer) }}"
                            onsubmit="return confirm('Confirm that authorized identity verification has been completed?')"
                            class="rounded-xl border border-emerald-200 p-4"
                        >
                            @csrf
                            @method('PATCH')

                            <input type="hidden" name="status" value="verified">
                            <input type="hidden" name="submission_id"
                                   value="{{ $profile->kyc_submission_id }}">

                            <h3 class="font-semibold text-emerald-800">
                                Approve Verification
                            </h3>

                            <p class="mt-2 text-xs text-slate-500">
                                Only approve after checking the Ghana Card details using your authorized verification procedure and, for assisted submissions, confirming the signed customer authorization.
                            </p>

                            <button
                                type="submit"
                                class="mt-4 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white"
                            >
                                Mark KYC Verified
                            </button>
                        </form>

                        <form
                            method="POST"
                            action="{{ route('admin.customers.kyc.update', $customer) }}"
                            class="rounded-xl border border-red-200 p-4"
                        >
                            @csrf
                            @method('PATCH')

                            <input type="hidden" name="status" value="rejected">
                            <input type="hidden" name="submission_id"
                                   value="{{ $profile->kyc_submission_id }}">

                            <h3 class="font-semibold text-red-800">
                                Reject Verification
                            </h3>

                            <textarea
                                name="reason"
                                required
                                minlength="10"
                                maxlength="1000"
                                rows="3"
                                placeholder="Explain why the submission was rejected"
                                class="mt-3 w-full rounded-lg border border-slate-300 p-3 text-sm"
                            ></textarea>

                            <button
                                type="submit"
                                class="mt-3 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white"
                            >
                                Reject KYC
                            </button>
                        </form>

                      @endif

                    </div>
                    @endif
                @endcan

            @else

                <p class="mt-5 text-sm text-slate-500">
                    There is no pending KYC submission requiring review.
                </p>

            @endif

        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6">

            <h2 class="text-lg font-bold">
                KYC Review History
            </h2>

            <div class="mt-5 space-y-4">

                @forelse($kycReviews as $review)

                    <div class="border-b border-slate-100 pb-4 text-sm">

                        <div class="flex justify-between gap-3">
                            <span class="font-semibold capitalize">
                                {{ $review->new_status }}
                            </span>

                            <span class="text-slate-500">
                                {{ $review->created_at->format('d M Y H:i') }}
                            </span>
                        </div>

                        <p class="mt-2 text-slate-500">
                            Reviewed by {{ $review->reviewer?->name ?? 'Unknown' }}
                        </p>

                        @if($review->reason)
                            <p class="mt-2 text-slate-700">
                                Reason: {{ $review->reason }}
                            </p>
                        @endif

                    </div>

                @empty

                    <p class="text-sm text-slate-500">
                        No KYC review decisions recorded yet.
                    </p>

                @endforelse

            </div>

        </section>


@canany(['customers.approve', 'customers.reject'])
    @if($customer->account_status === 'pending')
        <form
            method="POST"
            action="{{ route('admin.customers.reject', $customer) }}"
            class="mt-5 space-y-3"
        >
            @csrf
            @method('PATCH')

            <label class="block text-sm font-semibold">
                Reason for rejection
            </label>

            <textarea
                name="reason"
                required
                minlength="10"
                maxlength="1000"
                rows="3"
                class="w-full rounded-xl border border-slate-300 p-3 text-sm"
            ></textarea>

            <button
                type="submit"
                class="w-full rounded-xl bg-red-600 px-4 py-3 text-sm font-semibold text-white"
            >
                Reject Account
            </button>
        </form>
    @endif
@endcanany



    </div>

</div>

@endsection
