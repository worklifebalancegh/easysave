@php
    $status = $challenge->status->value;
    $message = match($status) {
        'pending' => 'Your enrollment is awaiting approval. Contributions are not yet accepted.',
        'pending_payment' => $pendingCount > 0
            ? 'Your first payment is awaiting verification. Activation is recorded after approval.'
            : 'Your enrollment is approved. Activation follows successful verification of the first contribution.',
        'active' => $state['target_reached']
            ? 'Your verified savings target has been reached. The challenge remains active until the required completion checks are passed.'
            : 'Your challenge is active. Track your contributions and scheduled instalments.',
        'completed' => 'Your challenge is marked completed. Payout eligibility is assessed separately.',
        'suspended' => 'This challenge is suspended. Contact customer support for assistance.',
        'rejected' => 'Your enrollment was not approved. Contact customer support for assistance.',
        'cancelled' => 'This challenge has been cancelled. Contributions are not accepted.',
        default => 'Check the recorded challenge status.',
    };
    $noticeClass = match($status) {
        'pending', 'pending_payment' => 'border-amber-200 bg-amber-50 text-amber-900',
        'suspended', 'rejected' => 'border-red-200 bg-red-50 text-red-800',
        'active', 'completed' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        default => 'border-slate-200 bg-slate-50 text-slate-700',
    };
@endphp
<div role="status" class="rounded-xl border p-4 text-sm {{ $noticeClass }}">
    {{ $message }}
</div>
