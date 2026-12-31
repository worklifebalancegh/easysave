
<div class="overflow-hidden rounded-2xl border bg-white">

    <div class="flex items-center justify-between gap-3 p-5">

        <h3 class="text-lg font-bold">
            Recent Payments
        </h3>

        <a href="{{ route('customer.payments.index') }}"
           class="text-sm font-semibold text-emerald-700">

            View All

        </a>

    </div>

    <div class="divide-y">

        @forelse($payments as $payment)

            <div class="flex flex-wrap items-center
                        justify-between gap-4 p-5">

                <div class="flex items-center gap-3">

                    <div class="flex h-11 w-11 shrink-0 items-center
                                justify-center rounded-full
                                bg-emerald-50 font-bold text-emerald-700">

                        {{ $payment->status === 'approved' ? '+' : '—' }}

                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-900">
                            {{ $payment->challenge?->name ?? 'Savings Contribution' }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            {{ $payment->payment_code }}
                        </p>

                        <p class="mt-1 text-xs text-slate-400">
                            {{ $payment->created_at->format('d M Y') }}
                        </p>
                    </div>

                </div>

                <div class="text-right">

                    <p class="font-bold text-slate-900">
                        GHS {{ number_format($payment->amount, 2) }}
                    </p>

                    @php
                        $paymentClass = match($payment->status) {
                            'approved' => 'text-emerald-700',
                            'pending' => 'text-amber-700',
                            'rejected' => 'text-red-600',
                            default => 'text-slate-500',
                        };
                    @endphp

                    <p class="mt-1 text-xs font-semibold
                              capitalize {{ $paymentClass }}">

                        {{ $payment->status === 'pending'
                            ? 'Awaiting Verification'
                            : $payment->status }}

                    </p>

                    @if(
                        $payment->status === 'approved'
                        && $payment->receipt
                        && $payment->receipt->status === 'issued'
                    )

                        <a href="{{ route(
                                'customer.receipts.download',
                                $payment->receipt
                            ) }}"
                           class="mt-2 inline-block text-xs
                                  font-semibold text-emerald-700">

                            Download Receipt

                        </a>

                    @endif

                </div>

            </div>

        @empty

            <div class="p-10 text-center text-sm text-slate-500">
                No payments have been submitted yet.
            </div>

        @endforelse

    </div>

</div>
