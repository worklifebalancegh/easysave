
@php

    $maturity = $challenge->maturity;

    $confirmed = $maturity?->isConfirmed() ?? false;

    $reached = $confirmed
        && $maturity->maturity_date->toDateString()
            < today('Africa/Accra')->toDateString();

    $fullyFunded = $challenge->status->value === 'completed'
        && bccomp(
            (string) $challenge->target_amount,
            '0.00',
            2
        ) > 0
        && bccomp(
            (string) $challenge->total_contributed,
            (string) $challenge->target_amount,
            2
        ) === 0;

@endphp

<section class="rounded-2xl border bg-white p-6">

    <h3 class="font-bold">
        Savings Maturity
    </h3>

    <div class="mt-5 grid gap-4 sm:grid-cols-2">

        <div>

            <p class="text-xs text-slate-500">
                Final Scheduled Contribution
            </p>

            <p class="mt-1 font-semibold">

                {{ $challenge->end_date
                    ?->format('d M Y') ?? '—' }}

            </p>

        </div>

        <div>

            <p class="text-xs text-slate-500">
                Contractual Maturity Date
            </p>

            <p class="mt-1 font-semibold">

                {{ $confirmed
                    ? $maturity->maturity_date->format('d M Y')
                    : 'Awaiting confirmation' }}

            </p>

        </div>

    </div>

    <div class="mt-5 rounded-xl bg-slate-50 p-4">

        @if(!$confirmed)

            <h4 class="font-semibold">
                Maturity Date Under Review
            </h4>

            <p class="mt-2 text-sm text-slate-500">

                Your contractual maturity date will be
                confirmed using your accepted savings agreement.

            </p>

        @elseif(!$fullyFunded)

            <h4 class="font-semibold">
                Savings Contributions In Progress
            </h4>

            <p class="mt-2 text-sm text-slate-500">

                Continue contributing towards your
                savings target.

            </p>

        @elseif(!$reached)

            <h4 class="font-semibold text-emerald-700">
                Savings Target Reached
            </h4>

            <p class="mt-2 text-sm text-slate-500">

                Your recorded savings target has been reached.
                Your savings remain subject to the agreed
                maturity terms.

            </p>

        @else

            <h4 class="font-semibold text-emerald-700">
                Maturity Reached
            </h4>

            <p class="mt-2 text-sm text-slate-500">

                Your savings are ready for payout eligibility
                assessment. Additional financial and identity
                checks are required before disbursement.

            </p>

        @endif

    </div>

</section>

@if($challenge->blockingPayoutRequest)

    <a href="{{ route(
        'customer.payouts.show',
        $challenge->blockingPayoutRequest
    ) }}"
       class="mt-5 block rounded-xl border px-5 py-3
              text-center text-sm font-semibold
              text-emerald-700">

        Track Payout Request

    </a>

@elseif(
    $confirmed
    && $reached
    && $fullyFunded
    && config('payouts.requests_enabled')
)

    <a href="{{ route(
        'customer.payouts.create',
        $challenge
    ) }}"
       class="mt-5 block rounded-xl bg-emerald-700
              px-5 py-3 text-center text-sm
              font-semibold text-white">

        Assess & Request Payout

    </a>

@endif
