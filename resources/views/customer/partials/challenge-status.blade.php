@php
    $statusValue = $status instanceof \BackedEnum
        ? $status->value
        : $status;

    $statusLabel = match($statusValue) {
        'pending' => 'Awaiting Approval',
        'pending_payment' => 'Awaiting First Payment',
        'active' => 'Active',
        'completed' => 'Completed',
        'suspended' => 'Suspended',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
        default => ucfirst($statusValue),
    };

    $statusClass = match($statusValue) {
        'active' => 'bg-emerald-50 text-emerald-700',
        'completed' => 'bg-blue-50 text-blue-700',
        'pending',
        'pending_payment' => 'bg-amber-50 text-amber-700',
        'rejected',
        'suspended' => 'bg-red-50 text-red-700',
        default => 'bg-slate-100 text-slate-600',
    };
@endphp

<span class="inline-flex rounded-full px-3 py-1
             text-xs font-semibold {{ $statusClass }}">
    {{ $statusLabel }}
</span>
