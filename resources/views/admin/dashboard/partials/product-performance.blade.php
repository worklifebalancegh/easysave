
<section class="rounded-2xl border border-slate-200
                bg-white p-6 shadow-sm">

    <div class="flex items-center justify-between gap-3">

        <div>

            <h3 class="font-bold text-slate-900">
                Savings Product Performance
            </h3>

            <p class="mt-1 text-xs text-slate-500">

                Active and first-payment-pending challenges

            </p>

        </div>

        @can('savings-products.manage')

            <a href="{{ route('admin.savings-products.index') }}"
               class="text-sm font-semibold text-emerald-700">

                Manage Products

            </a>

        @endcan

    </div>

    <div class="mt-6 space-y-6">

        @forelse($products as $product)

            @php
                $target = (string) $product->target_amount;
                $funded = (string) $product->funded_amount;

                $progress = bccomp($target, '0', 2) > 0
                    ? bcmul(
                        bcdiv($funded, $target, 6),
                        '100',
                        1
                    )
                    : '0.0';

                $barWidth = min(
                    100,
                    max(0, (float) $progress)
                );
            @endphp

            <div>

                <div class="flex items-start
                            justify-between gap-3">

                    <div>

                        <p class="text-sm font-semibold">

                            {{ $product->product_name
                                ?? 'Archived product' }}

                        </p>

                        <p class="mt-1 text-xs text-slate-500">

                            {{ $product->product_code ?? '—' }}

                            ·

                            {{ number_format(
                                $product->challenge_count
                            ) }} challenges

                        </p>

                    </div>

                    <span class="text-sm font-bold
                                 text-emerald-700">

                        {{ $progress }}%

                    </span>

                </div>

                <div class="mt-3 h-2 overflow-hidden
                            rounded-full bg-slate-100">

                    <div class="h-full rounded-full bg-emerald-600"
                         style="width: {{ $barWidth }}%">

                    </div>

                </div>

                <div class="mt-2 flex flex-wrap
                            justify-between gap-2 text-xs
                            text-slate-500">

                    <span>

                        Funded:
                        GHS {{ $money($funded) }}

                    </span>

                    <span>

                        Target:
                        GHS {{ $money($target) }}

                    </span>

                </div>

            </div>

        @empty

            <p class="py-5 text-sm text-slate-500">

                No applicable savings challenges found.

            </p>

        @endforelse

    </div>

    <p class="mt-6 text-xs text-slate-500">

        Showing up to 10 products ranked by current
        challenge enrollment count.

    </p>

</section>
