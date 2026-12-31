<section id="payments" class="scroll-mt-4 overflow-hidden rounded-2xl border bg-white">
    <div class="p-5">
        <h2 class="text-lg font-bold">Payments &amp; receipts</h2>
        <p class="mt-1 text-sm text-slate-500">Payment history for this challenge only.</p>
        <form method="GET" action="{{ route('customer.savings.show', $challenge) }}#payments" class="mt-4 flex flex-wrap items-end gap-3">
            <input type="hidden" name="schedule_status" value="{{ $scheduleFilter }}">
            <div>
                <label for="payment_status" class="mb-1 block text-xs font-semibold">Filter payments</label>
                <select id="payment_status" name="payment_status" class="rounded-lg border-slate-300 text-sm">
                    @foreach(['all' => 'All payments', 'approved' => 'Approved', 'pending' => 'Pending verification', 'rejected' => 'Rejected'] as $value => $label)
                        <option value="{{ $value }}" @selected($paymentFilter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Apply</button>
        </form>
    </div>
    <div class="divide-y">
        @forelse($payments as $payment)
            @php
                $paymentStatus = match($payment->status) {
                    'approved' => 'Approved',
                    'pending' => 'Awaiting verification',
                    'rejected' => 'Rejected',
                    default => ucfirst($payment->status),
                };
                $paymentClass = match($payment->status) {
                    'approved' => 'text-emerald-700',
                    'pending' => 'text-amber-700',
                    'rejected' => 'text-red-700',
                    default => 'text-slate-600',
                };
            @endphp
            <article class="flex flex-wrap items-start justify-between gap-4 p-5">
                <div>
                    <p class="break-all text-sm font-semibold text-slate-900">{{ $payment->payment_code }}</p>
                    <p class="mt-1 text-xs text-slate-500">Submitted {{ ($payment->submitted_at ?? $payment->created_at)?->timezone('Africa/Accra')->format('d M Y') ?? '—' }}</p>
                    @if($payment->status === 'approved' && $payment->receipt?->status === 'issued')
                        <a href="{{ route('customer.receipts.show', $payment->receipt) }}" class="mt-2 inline-block text-xs font-semibold text-emerald-700">View receipt</a>
                        <a href="{{ route('customer.receipts.download', $payment->receipt) }}" class="ml-3 mt-2 inline-block text-xs font-semibold text-emerald-700">Download PDF</a>
                    @endif
                </div>
                <div class="text-right">
                    <p class="font-bold">GHS {{ number_format($payment->amount, 2) }}</p>
                    <p class="mt-1 text-xs font-semibold {{ $paymentClass }}">{{ $paymentStatus }}</p>
                </div>
            </article>
        @empty
            <p class="p-8 text-center text-sm text-slate-500">No payments match this filter.</p>
        @endforelse
    </div>
    @if($payments->hasPages())
        <div class="border-t p-4">{{ $payments->links() }}</div>
    @endif
</section>
