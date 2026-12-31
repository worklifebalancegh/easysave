@php
    $target = (string) $target;
    $contributed = (string) $contributed;

    $remaining = bcsub($target, $contributed, 2);

    $remaining = bccomp($remaining, '0', 2) > 0
        ? $remaining
        : '0.00';

    $percentage = bccomp($target, '0', 2) > 0
        ? round(
            min(100, max(0, (float) bcdiv(
                bcmul($contributed, '100', 4),
                $target,
                2
            ))),
            1
        )
        : 0;
@endphp

<div class="space-y-3">

    <div class="flex items-end justify-between gap-3">
        <div>
            <p class="text-xs text-slate-500">
                {{ $contributionLabel ?? 'Total Contributed' }}
            </p>

            <p class="mt-1 text-xl font-bold text-slate-900">
                GHS {{ number_format($contributed, 2) }}
            </p>
        </div>

        <span class="text-sm font-semibold text-emerald-700">
            {{ $percentage }}%
        </span>
    </div>

    <div class="h-2.5 overflow-hidden rounded-full bg-slate-100"
         role="progressbar"
         aria-label="Savings progress"
         aria-valuenow="{{ $percentage }}"
         aria-valuemin="0"
         aria-valuemax="100">

        <div class="h-full rounded-full bg-emerald-600"
             style="width: {{ $percentage }}%">
        </div>
    </div>

    <div class="flex flex-wrap justify-between gap-2
                text-xs text-slate-500">

        <span>
            Target: GHS {{ number_format($target, 2) }}
        </span>

        <span>
            Remaining: GHS {{ number_format($remaining, 2) }}
        </span>

    </div>

</div>
