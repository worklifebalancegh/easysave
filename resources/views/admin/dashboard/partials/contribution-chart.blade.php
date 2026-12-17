
@php
    $chart = collect($contributions['chart']);

    // Floating-point conversion is for visual bar heights only.
    // Financial calculations remain decimal-based.

    $maximum = max(
        1,
        (float) $chart->max('amount')
    );
@endphp

<section class="rounded-2xl border border-slate-200
                bg-white p-6 shadow-sm">

    <div class="flex flex-wrap items-start
                justify-between gap-4">

        <div>

            <h3 class="font-bold text-slate-900">
                Contribution Performance
            </h3>

            <p class="mt-1 text-xs text-slate-500">
                {{ $from->format('d M Y') }}
                –
                {{ $to->format('d M Y') }}
            </p>

        </div>

        <a href="{{ route('admin.finance.ledger') }}"
           class="text-sm font-semibold text-emerald-700">

            View Ledger &rarr;

        </a>

    </div>

    <div class="mt-6">

        <p class="text-xs text-slate-500">
            Gross posted contributions
        </p>

        <h2 class="mt-1 text-3xl font-bold text-emerald-800">

            GHS {{ $money($contributions['gross_amount']) }}

        </h2>

    </div>

    <div class="mt-6 overflow-x-auto">

        <div class="flex min-w-full items-end gap-3"
             style="width: {{ max(100, $chart->count() * 4) }}%">

            @foreach($chart as $item)

                @php
                    $height = min(
                        100,
                        max(
                            0,
                            ((float) $item['amount'] / $maximum) * 100
                        )
                    );
                @endphp

                <div class="min-w-[32px] flex-1">

                    <div class="flex h-44 items-end
                                rounded-lg bg-slate-50">

                        <div class="w-full rounded-t-md
                                    bg-emerald-600
                                    hover:bg-emerald-700"
                             style="height: {{ $height }}%"
                             title="{{ $item['label'] }}:
                                    GHS {{ $money($item['amount']) }}"
                             aria-label="{{ $item['label'] }}:
                                         GHS {{ $money($item['amount']) }}">

                        </div>

                    </div>

                    <p class="mt-2 text-center text-[10px]
                              text-slate-500">

                        {{ $item['label'] }}

                    </p>

                </div>

            @endforeach

        </div>

    </div>

    <div class="mt-6 grid grid-cols-2 gap-4
                border-t border-slate-100 pt-5">

        <div>

            <p class="text-xs text-slate-500">
                Contribution postings
            </p>

            <p class="mt-1 text-xl font-bold">

                {{ number_format($contributions['posting_count']) }}

            </p>

        </div>

        <div>

            <p class="text-xs text-slate-500">
                Contributing customers
            </p>

            <p class="mt-1 text-xl font-bold">

                {{ number_format(
                    $contributions['contributing_customers']
                ) }}

            </p>

        </div>

    </div>

    <details class="mt-5 border-t pt-4">

        <summary class="cursor-pointer text-sm
                        font-semibold text-emerald-700">

            View Contribution Data

        </summary>

        <div class="mt-3 divide-y">

            @foreach($chart as $item)

                <div class="flex justify-between
                            gap-3 py-2 text-sm">

                    <span>{{ $item['label'] }}</span>

                    <span class="font-semibold">

                        GHS {{ $money($item['amount']) }}

                    </span>

                </div>

            @endforeach

        </div>

    </details>

    <p class="mt-4 text-xs leading-5 text-slate-500">

        Gross contributions exclude pending payment submissions
        and are shown before any subsequent reversals.

    </p>

</section>
