
<div class="space-y-6">

    @if($monitor['has_exception'])

        <div class="rounded-xl border border-red-200
                    bg-red-50 p-5 text-red-800">

            <h3 class="font-bold">
                Savings Record Exception
            </h3>

            <p class="mt-2 text-sm">

                Inconsistent savings or schedule records
                have been detected.

                Investigate the underlying payment,
                contribution allocation and financial ledger
                records before proceeding with maturity
                or payout processing.

            </p>

        </div>

    @endif

    @if($monitor['fully_funded'])

        <div class="rounded-xl border border-emerald-200
                    bg-emerald-50 p-5 text-emerald-800">

            <h3 class="font-bold">
                Challenge Fully Funded
            </h3>

            <p class="mt-2 text-sm">

                The recorded savings target has been reached
                and all scheduled installments are funded.

                Maturity and payout eligibility remain
                subject to the applicable product rules
                and financial verification.

            </p>

        </div>

    @endif

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">
            Contribution Performance
        </h3>

        <div class="mt-5 grid gap-4 sm:grid-cols-3">

            @foreach([
                'Savings Target' => $challenge->target_amount,
                'Recorded Funding' => $challenge->total_contributed,
                'Remaining Target' => $monitor['remaining_target'],
            ] as $label => $amount)

                <div class="rounded-xl bg-slate-50 p-4">

                    <p class="text-xs text-slate-500">
                        {{ $label }}
                    </p>

                    <p class="mt-2 font-bold">

                        GHS {{ number_format($amount, 2) }}

                    </p>

                </div>

            @endforeach

        </div>

        <div class="mt-5">

            <div class="flex justify-between text-xs">

                <span>Funding Progress</span>

                <strong>
                    {{ $monitor['funding_progress'] }}%
                </strong>

            </div>

            <div class="mt-2 h-3 overflow-hidden
                        rounded-full bg-slate-100">

                <div class="h-full rounded-full bg-emerald-600"
                     style="width: {{ min(
                         100,
                         max(
                             0,
                             (float) $monitor['funding_progress']
                         )
                     ) }}%">

                </div>

            </div>

        </div>

        <div class="mt-6 grid gap-4 sm:grid-cols-2">

            <div>

                <p class="text-xs text-slate-500">
                    Funded Installments
                </p>

                <p class="mt-1 font-bold">

                    {{ $monitor['funded_installments'] }}

                    /

                    {{ $monitor['installments'] }}

                </p>

            </div>

            @if($challenge->status->value === 'active')

                <div>

                    <p class="text-xs text-slate-500">
                        Overdue Installments
                    </p>

                    <p class="mt-1 font-bold text-amber-700">
                        {{ $monitor['overdue_installments'] }}
                    </p>

                </div>

                <div>

                    <p class="text-xs text-slate-500">
                        Overdue Amount
                    </p>

                    <p class="mt-1 font-bold text-amber-700">

                        GHS {{ number_format(
                            $monitor['overdue_amount'],
                            2
                        ) }}

                    </p>

                </div>

            @endif

            <div>

                <p class="text-xs text-slate-500">
                    Scheduled End Date
                </p>

                <p class="mt-1 font-bold">

                    {{ $challenge->end_date
                        ?->format('d M Y') ?? '—' }}

                </p>

            </div>

        </div>

    </section>

    @if(
        $monitor['next_outstanding']
        && $challenge->status->canSubmitPayment()
    )

        @php
            $next = $monitor['next_outstanding'];
        @endphp

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">
                Earliest Outstanding Installment
            </h3>

            <div class="mt-4 grid gap-4 sm:grid-cols-3">

                <div>

                    <p class="text-xs text-slate-500">Period</p>

                    <p class="font-bold">
                        {{ $next->period_number }}
                    </p>

                </div>

                <div>

                    <p class="text-xs text-slate-500">Due Date</p>

                    <p class="font-bold">
                        {{ $next->due_date->format('d M Y') }}
                    </p>

                </div>

                <div>

                    <p class="text-xs text-slate-500">
                        Outstanding Amount
                    </p>

                    <p class="font-bold">

                        GHS {{ number_format(
                            $next->outstanding_amount,
                            2
                        ) }}

                    </p>

                </div>

            </div>

        </section>

    @endif

</div>
