
@extends('layouts.admin')

@section('title', 'Payment Management')
@section('page_heading', 'Payment Management')

@section('content')

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold">Customer payments</h2>
            <p class="mt-1 text-sm text-slate-500">Manage contribution claims and verification.</p>
        </div>
        @can('payments.record')
            <a href="{{ route('admin.payments.record.index') }}" class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">+ Record customer payment</a>
        @endcan
    </div>
    <div class="flex flex-wrap gap-3">
        @foreach(['' => 'All', 'pending' => 'Pending',
                  'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
            <a
                href="{{ route('admin.payments.index', $value ? ['status' => $value] : []) }}"
                class="rounded-lg border bg-white px-4 py-2 text-sm font-semibold"
            >
                {{ $label }}
            </a>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-2xl border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-slate-500">
                <tr>
                    <th class="px-5 py-4">Reference</th>
                    <th class="px-5 py-4">Customer</th>
                    <th class="px-5 py-4">Amount</th>
                    <th class="px-5 py-4">Status</th>
                    <th class="px-5 py-4">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($payments as $payment)
                    <tr>
                        <td class="px-5 py-4">
                            {{ $payment->transaction_reference }}
                        </td>
                        <td class="px-5 py-4">
                            {{ $payment->customer->name }}
                            @if($payment->recorded_by_staff_id)
                                <p class="mt-1 text-xs text-slate-500">Staff recorded · {{ $payment->recordedByStaff?->name ?? 'Officer #'.$payment->recorded_by_staff_id }}</p>
                            @endif
                        </td>
                        <td class="px-5 py-4 font-semibold">
                            GHS {{ number_format($payment->amount, 2) }}
                        </td>
                        <td class="px-5 py-4 capitalize">
                            {{ $payment->status }}
                        </td>
                        <td class="px-5 py-4">
                            <a
                                href="{{ route('admin.payments.show', $payment) }}"
                                class="font-semibold text-emerald-700"
                            >
                                {{ auth()->user()->can('payments.approve') || auth()->user()->can('payments.reject') ? 'Review' : 'View' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-5 py-12 text-center text-slate-500">
                            No payments found.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $payments->links() }}
</div>

@endsection
