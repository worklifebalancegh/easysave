<div class="flex flex-col rounded-2xl border border-slate-200
            bg-white p-5 shadow-sm">

    <div class="flex flex-wrap items-start justify-between gap-3">

        <p class="text-xs font-semibold text-emerald-700">
            {{ $challenge->challenge_code }}
        </p>

        @include('customer.partials.challenge-status', [
            'status' => $challenge->status
        ])

    </div>

    <h3 class="mt-3 text-lg font-bold text-slate-900">
        {{ $challenge->name }}
    </h3>

    <p class="mt-1 text-xs text-slate-500">
        Final due date:
        {{ $challenge->end_date?->format('d M Y') ?? 'Not set' }}
    </p>

    <div class="my-5">

        @include('customer.partials.savings-progress', [
            'target' => $challenge->target_amount,
            'contributed' => $challenge->total_contributed,
        ])

    </div>

    @if(
        $challenge->status ===
            \App\Enums\SavingsChallengeStatus::Active
        && bccomp(
            (string) $challenge->total_contributed,
            (string) $challenge->target_amount,
            2
        ) >= 0
    )
        <div class="mb-4 rounded-xl bg-emerald-50 p-3
                    text-xs font-medium text-emerald-700">

            Savings target reached. Awaiting completion.

        </div>
    @endif

    <div class="mt-auto flex flex-wrap items-center
                justify-between gap-3 border-t pt-4">

        <a href="{{ route('customer.savings.show', $challenge) }}"
           class="text-sm font-semibold text-slate-700">

            View Details

        </a>

        @if(
            $challenge->status->canSubmitPayment()
            && bccomp(
                (string) $challenge->total_contributed,
                (string) $challenge->target_amount,
                2
            ) < 0
        )

            <a href="{{ route('customer.payments.create', $challenge) }}"
               class="rounded-lg bg-emerald-600 px-4 py-2
                      text-xs font-semibold text-white
                      hover:bg-emerald-700">

                {{ $challenge->status->value === 'pending_payment'
                    ? 'First Contribution'
                    : 'Contribute' }}

            </a>

        @endif

    </div>

</div>
