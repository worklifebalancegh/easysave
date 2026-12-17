
<section class="rounded-2xl border bg-white p-6">

    <div class="flex flex-wrap items-center
                justify-between gap-3">

        <div>

            <h3 class="font-bold">Savings Portfolio</h3>

            <p class="mt-1 text-xs text-slate-500">
                {{ $savingsSummary['total'] }} savings challenges
            </p>

        </div>

        <span class="rounded-xl bg-emerald-50
                     px-4 py-2 text-sm text-emerald-800">

            {{ $savingsSummary['active'] }} Active

        </span>


        @can('savings-challenges.view')

            <a href="{{ route(
                'admin.savings-challenges.index',
                [
                    'customer_id' => $customer->id,
                ]
            ) }}"
               class="inline-flex rounded-xl border px-4 py-2
                      text-sm font-semibold text-emerald-700">

                View All Customer Savings Challenges

            </a>

        @endcan

    </div>

    <div class="mt-6 space-y-4">

        @forelse($challenges as $challenge)

            @php
                $target = (string) $challenge->target_amount;

                $funded = (string) $challenge->total_contributed;

                $progress = bccomp($target, '0', 2) > 0
                    ? bcmul(
                        bcdiv($funded, $target, 6),
                        '100',
                        1
                    )
                    : '0.0';

                $remaining = bcsub($target, $funded, 2);

                $remaining = bccomp($remaining, '0', 2) < 0
                    ? '0.00'
                    : $remaining;

                $status = $challenge->status->value;
            @endphp

            <article class="rounded-2xl border p-5">

                <div class="flex flex-wrap items-start
                            justify-between gap-3">

                    <div>

                        <h4 class="font-bold">

                            {{ $challenge->name
                                ?? $challenge->product?->name
                                ?? 'Savings Challenge' }}

                        </h4>

                        <p class="mt-1 text-xs text-slate-500">

                            {{ $challenge->product?->name
                                ?? 'Archived Product' }}

                            · Challenge #{{ $challenge->id }}

                        </p>

                    </div>

                    <span class="rounded-full bg-slate-100
                                 px-3 py-1 text-xs capitalize">

                        {{ str_replace('_', ' ', $status) }}

                    </span>

                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-3">

                    @foreach([
                        'Savings Target' => $target,
                        'Recorded Contributions' => $funded,
                        'Remaining Target' => $remaining,
                    ] as $label => $amount)

                        <div>

                            <p class="text-xs text-slate-500">
                                {{ $label }}
                            </p>

                            <p class="mt-1 font-bold">
                                GHS {{ $money($amount) }}
                            </p>

                        </div>

                    @endforeach

                </div>

                <div class="mt-5">

                    <div class="flex justify-between text-xs">
                        <span>Funding Progress</span>
                        <strong>{{ $progress }}%</strong>
                    </div>

                    <div class="mt-2 h-2 overflow-hidden
                                rounded-full bg-slate-100">

                        <div class="h-full rounded-full bg-emerald-600"
                             style="width: {{ min(
                                 100,
                                 max(0, (float) $progress)
                             ) }}%">

                        </div>

                    </div>

                </div>

                <div class="mt-5 grid gap-3
                            border-t pt-4 text-xs sm:grid-cols-2">

                    <p>
                        Start Date:
                        <strong>
                            {{ $challenge->start_date?->format('d M Y') }}
                        </strong>
                    </p>

                    <p>
                        Scheduled End:
                        <strong>
                            {{ $challenge->end_date?->format('d M Y') }}
                        </strong>
                    </p>

                    <p>
                        Agreement:
                        <strong>

                            {{ $challenge->has_accepted_agreement
                                ? 'Acceptance recorded'
                                : 'No acceptance recorded' }}

                        </strong>
                    </p>

                    @if($status === 'active')

                        <p>
                            Overdue Installments:
                            <strong class="text-amber-700">
                                {{ $challenge->overdue_installments_count }}
                            </strong>
                        </p>

                    @endif

                </div>

                <a href="{{ route(
                    'admin.savings-challenges.show',
                    $challenge
                ) }}"
                   class="mt-5 inline-flex rounded-xl border
                          px-4 py-2 text-sm font-semibold
                          text-emerald-700">

                    Manage Challenge &rarr;

                </a>

            </article>

        @empty

            <div class="rounded-xl bg-slate-50
                        p-8 text-center text-sm text-slate-500">

                This customer has no savings challenges.

            </div>

        @endforelse

    </div>

    <div class="mt-6">
        {{ $challenges->links() }}
    </div>

    <p class="mt-4 text-xs text-slate-500">

        Challenge funding progress is not a confirmation
        of available withdrawal funds or payout eligibility.

    </p>

</section>
