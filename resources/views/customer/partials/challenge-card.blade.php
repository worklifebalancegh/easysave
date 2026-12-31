@php
    $verified = $verifiedByChallenge[$challenge->id] ?? '0.00';
    $pendingCount = $pendingByChallenge[$challenge->id]['count'] ?? 0;
    $recorded = (string) $challenge->total_contributed;
    $target = (string) $challenge->target_amount;
    $matches = bccomp($recorded, $verified, 2) === 0;
    $targetReached = bccomp($verified, $target, 2) >= 0 && bccomp($target, '0', 2) > 0;
@endphp
<div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="text-xs font-semibold text-emerald-700">{{ $challenge->challenge_code }}</p>
        @include('customer.partials.challenge-status', ['status' => $challenge->status])
    </div>
    <h3 class="mt-3 text-lg font-bold text-slate-900">{{ $challenge->name }}</h3>
    <p class="mt-1 text-xs text-slate-500">Final due date: {{ $challenge->end_date?->format('d M Y') ?? 'Not set' }}</p>
    <div class="my-5">
        @include('customer.partials.savings-progress', [
            'target' => $target,
            'contributed' => $verified,
            'contributionLabel' => 'Verified contributions',
        ])
    </div>

    @if(!$matches)
        <p class="mb-4 rounded-xl bg-amber-50 p-3 text-xs text-amber-800">Recorded and verified contributions differ. Contact support before contributing again.</p>
    @elseif($pendingCount > 0)
        <p class="mb-4 rounded-xl bg-amber-50 p-3 text-xs text-amber-800">{{ $pendingCount }} payment(s) awaiting verification.</p>
    @elseif($challenge->status->value === 'active' && $targetReached)
        <p class="mb-4 rounded-xl bg-emerald-50 p-3 text-xs text-emerald-800">Savings target reached. Completion is subject to the required checks.</p>
    @elseif($challenge->status->value === 'completed')
        <p class="mb-4 rounded-xl bg-blue-50 p-3 text-xs text-blue-800">Completed. View your challenge for payout information.</p>
    @endif

    <div class="mt-auto flex flex-wrap items-center justify-between gap-3 border-t pt-4">
        <a href="{{ route('customer.savings.show', $challenge) }}" class="text-sm font-semibold text-slate-700">View details</a>
        @if(($canContribute ?? false) && $matches && $pendingCount === 0
            && $challenge->status->canSubmitPayment() && bccomp($target, '0', 2) > 0
            && bccomp($verified, $target, 2) < 0)
            <a href="{{ route('customer.payments.create', $challenge) }}" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                {{ $challenge->status->value === 'pending_payment' ? 'First contribution' : 'Contribute' }}
            </a>
        @endif
    </div>
</div>
