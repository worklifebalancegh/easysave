<section class="overflow-hidden rounded-2xl border bg-white">
    <div class="p-5">
        <h2 class="text-lg font-bold">Payout history for this challenge</h2>
        <p class="mt-1 text-sm text-slate-500">Track requests, reservations and test settlements through the existing payout workflow.</p>
    </div>
    <div class="divide-y">
        @forelse($payouts as $payout)
            @php
                $status = $payout->status->value;
                $transferStatus = $payout->activeDisbursement?->status?->value;
                $label = match(true) {
                    $transferStatus === 'uncertain' => 'On hold — transfer outcome uncertain',
                    $status === 'settled' => 'Settled — test only',
                    $status === 'approved' => 'Approved — funds reserved',
                    default => $payout->status->label(),
                };
            @endphp
            <a href="{{ route('customer.payouts.show', $payout) }}" class="flex flex-wrap items-start justify-between gap-4 p-5 hover:bg-slate-50">
                <div>
                    <p class="break-all text-sm font-semibold">{{ $payout->reference }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ $payout->requested_at?->timezone('Africa/Accra')->format('d M Y') ?? '—' }}</p>
                </div>
                <div class="text-right">
                    <p class="font-bold">GHS {{ number_format($payout->net_amount, 2) }}</p>
                    <p class="mt-1 text-xs font-semibold text-slate-600">{{ $label }}</p>
                </div>
            </a>
        @empty
            <p class="p-8 text-center text-sm text-slate-500">No payout requests for this challenge.</p>
        @endforelse
    </div>
    @if($payouts->hasPages())
        <div class="border-t p-4">{{ $payouts->links() }}</div>
    @endif
</section>
