@extends('layouts.customer')

@section('title', 'My Payments')
@section('page_heading', 'My Payments')

@section('dashboard-content')

<div class="space-y-6">

    <div>

        <h2 class="text-2xl font-bold">
            Payment History
        </h2>

        <p class="mt-1 text-sm text-slate-500">
            Track your contributions, verification status
            and payment receipts.
        </p>

    </div>


    @if(session('success'))

        <div role="status"
             class="rounded-xl border border-emerald-200
                    bg-emerald-50 p-4 text-sm text-emerald-800">

            {{ session('success') }}

        </div>

    @endif


    {{-- Payment Summary --}}

    <div class="grid gap-4 sm:grid-cols-3">

        @foreach([
            [
                'status' => 'approved',
                'label' => 'Approved Payments',
                'color' => 'text-emerald-700',
            ],
            [
                'status' => 'pending',
                'label' => 'Pending Verification',
                'color' => 'text-amber-700',
            ],
            [
                'status' => 'rejected',
                'label' => 'Rejected Submissions',
                'color' => 'text-red-600',
            ],
        ] as $item)

            @php
                $record = $summary->get($item['status']);
            @endphp

            <div class="rounded-2xl border bg-white p-5">

                <p class="text-sm text-slate-500">
                    {{ $item['label'] }}
                </p>

                <p class="mt-2 text-xl font-bold {{ $item['color'] }}">

                    GHS {{ number_format(
                        $record?->total_amount ?? 0, 2
                    ) }}

                </p>

                <p class="mt-1 text-xs text-slate-500">
                    {{ $record?->payment_count ?? 0 }} submissions
                </p>

            </div>

        @endforeach

    </div>


    {{-- Payment Filters --}}

    <form method="GET"
          action="{{ route('customer.payments.index') }}"
          class="flex flex-wrap items-end gap-3
                 rounded-2xl border bg-white p-4">

        <div class="min-w-0 flex-1">

            <label for="search"
                   class="mb-1 block text-xs font-semibold">

                Search Payment

            </label>

            <input id="search"
                   name="search"
                   type="search"
                   maxlength="120"
                   value="{{ request('search') }}"
                   placeholder="Payment code or reference"
                   class="w-full rounded-xl border-slate-300
                          text-sm">

        </div>

        <div>

            <label for="status"
                   class="mb-1 block text-xs font-semibold">

                Status

            </label>

            <select id="status"
                    name="status"
                    class="rounded-xl border-slate-300 text-sm">

                <option value="">All Payments</option>

                @foreach([
                    'pending',
                    'approved',
                    'rejected'
                ] as $status)

                    <option value="{{ $status }}"
                        @selected(request('status') === $status)>

                        {{ ucfirst($status) }}

                    </option>

                @endforeach

            </select>

        </div>

        <button type="submit"
                class="rounded-xl bg-slate-900
                       px-5 py-2.5 text-sm
                       font-semibold text-white">

            Filter

        </button>

        <a href="{{ route('customer.payments.index') }}"
           class="rounded-xl border px-4 py-2.5 text-sm">

            Reset

        </a>

    </form>


    {{-- Payment Records --}}

    <div class="space-y-4">

        @forelse($payments as $payment)

            @php
                $statusClass = match($payment->status) {
                    'approved' =>
                        'bg-emerald-50 text-emerald-700',
                    'pending' =>
                        'bg-amber-50 text-amber-700',
                    'rejected' =>
                        'bg-red-50 text-red-700',
                    default =>
                        'bg-slate-100 text-slate-600',
                };
            @endphp

            <article class="rounded-2xl border bg-white p-5">

                <div class="flex flex-wrap items-start
                            justify-between gap-4">

                    <div>

                        <p class="text-xs font-semibold
                                  text-slate-500">

                            {{ $payment->payment_code }}

                        </p>
                        @if($payment->recorded_by_staff_id)
                            <p class="mt-1 text-xs font-medium text-slate-500">Recorded on your behalf by EasySaveGH staff</p>
                        @endif

                        <h3 class="mt-1 font-bold">

                            {{ $payment->challenge?->name
                                ?? 'Savings Contribution' }}

                        </h3>

                        <p class="mt-1 text-xs text-slate-500">

                            Submitted:
                            {{ $payment->created_at->format(
                                'd M Y, h:i A'
                            ) }}

                        </p>

                    </div>

                    <div class="text-right">

                        <p class="text-lg font-bold">

                            GHS {{ number_format(
                                $payment->amount, 2
                            ) }}

                        </p>

                        <span class="mt-2 inline-flex rounded-full
                                     px-3 py-1 text-xs font-semibold
                                     {{ $statusClass }}">

                            {{ ucfirst($payment->status) }}

                        </span>

                    </div>

                </div>


                <div class="mt-4 grid gap-3 rounded-xl
                            bg-slate-50 p-4 sm:grid-cols-2">

                    <div>

                        <p class="text-xs text-slate-500">
                            Transaction Reference
                        </p>

                        <p class="mt-1 break-all text-sm font-medium">

                            {{ $payment->transaction_reference }}

                        </p>

                    </div>

                    <div>

                        <p class="text-xs text-slate-500">
                            Payment Method
                        </p>

                        <p class="mt-1 text-sm font-medium">

                            {{ strtoupper($payment->provider) }}
                            Mobile Money

                        </p>

                    </div>

                </div>


                @if($payment->status === 'pending')

                    <p class="mt-4 text-sm text-amber-700">

                        Your payment is awaiting verification.
                        Please do not submit the same transaction again.

                    </p>

                @elseif($payment->status === 'approved')

                    <div class="mt-4 flex flex-wrap
                                items-center justify-between gap-3">

                        <p class="text-sm text-emerald-700">

                            Your contribution has been approved.

                        </p>

                        @if(
                            $payment->receipt
                            && $payment->receipt->status === 'issued'
                        )

                            <a href="{{ route(
                                    'customer.receipts.download',
                                    $payment->receipt
                                ) }}"
                               class="rounded-lg border
                                      border-emerald-600 px-4 py-2
                                      text-xs font-semibold
                                      text-emerald-700">

                                Download Receipt

                            </a>

                        @endif

                    </div>

                @elseif($payment->status === 'rejected')

                    <div class="mt-4 rounded-xl
                                bg-red-50 p-4 text-sm text-red-700">

                        <p class="font-semibold">
                            Payment Not Approved
                        </p>

                        <p class="mt-2">

                            {{ $payment->rejection_reason
                                ?: 'Please contact customer support.' }}

                        </p>

                        <p class="mt-2 text-xs">

                            Do not transfer money again if the
                            original amount was successfully sent.
                            Contact support if necessary.

                        </p>

                    </div>

                @endif

                <a href="{{ route('customer.support.create', [
                    'category' => 'payment',
                    'payment_id' => $payment->id,
                ]) }}"
                   class="text-sm font-semibold text-emerald-700">

                    Report a Payment Issue

                </a>

            </article>

        @empty

            <div class="rounded-2xl border bg-white
                        p-10 text-center">

                <h3 class="font-bold">
                    No Payments Found
                </h3>

                <p class="mt-2 text-sm text-slate-500">
                    Your submitted contributions will appear here.
                </p>

                <a href="{{ route('customer.savings.index') }}"
                   class="mt-5 inline-flex rounded-xl
                          bg-emerald-600 px-5 py-3
                          text-sm font-semibold text-white">

                    View My Savings

                </a>

            </div>

        @endforelse

    </div>

    {{ $payments->links() }}

</div>

@endsection
