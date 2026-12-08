
@php

    $status = $challenge->status instanceof \BackedEnum
        ? $challenge->status->value
        : $challenge->status;

@endphp

@if($status === 'pending')

    <div class="rounded-2xl border border-amber-200
                bg-amber-50 p-5 text-amber-800">

        <h3 class="font-bold">

            Enrollment Awaiting Approval

        </h3>

        <p class="mt-2 text-sm leading-6">

            Your savings enrollment has been received.
            Our team will review your application.

            Please wait for approval before making
            your first contribution.

        </p>

    </div>

@elseif($status === 'pending_payment')

    <div class="rounded-2xl border border-blue-200
                bg-blue-50 p-5 text-blue-800">

        <h3 class="font-bold">

            Your Savings Enrollment Is Approved

        </h3>

        @if($pendingPayments->isNotEmpty())

            <p class="mt-2 text-sm leading-6">

                Your first contribution has been submitted
                and is awaiting verification.

                Your savings challenge will become active
                once the payment is approved.

            </p>

            <a href="{{ route('customer.payments.index') }}"
               class="mt-4 inline-block text-sm
                      font-semibold underline">

                Track My Payment

            </a>

        @else

            <p class="mt-2 text-sm leading-6">

                You can now make your first contribution.
                Your savings challenge will become active
                after successful payment verification.

            </p>

            <a href="{{ route(
                    'customer.payments.create',
                    $challenge
                ) }}"
               class="mt-4 inline-flex rounded-xl
                      bg-emerald-600 px-5 py-3
                      text-sm font-semibold text-white">

                Make First Contribution

            </a>

        @endif

    </div>

@elseif($status === 'active')

    <div class="rounded-2xl border border-emerald-200
                bg-emerald-50 p-5 text-emerald-800">

        <h3 class="font-bold">

            Your Savings Challenge Is Active

        </h3>

        <p class="mt-2 text-sm leading-6">

            Track your savings progress and continue
            contributing towards your savings target.

        </p>

    </div>

@elseif($status === 'completed')

    <div class="rounded-2xl border border-emerald-200
                bg-emerald-50 p-5 text-emerald-800">

        <h3 class="font-bold">

            Savings Challenge Completed

        </h3>

        <p class="mt-2 text-sm leading-6">

            Your savings challenge has been marked
            as completed.

            Any payout will be processed according
            to the applicable savings agreement.

        </p>

    </div>

@elseif($status === 'rejected')

    <div class="rounded-2xl border border-red-200
                bg-red-50 p-5 text-red-800">

        <h3 class="font-bold">

            Enrollment Not Approved

        </h3>

        <p class="mt-2 text-sm leading-6">

            Please contact customer support for
            assistance with your enrollment.

        </p>

    </div>

@endif
