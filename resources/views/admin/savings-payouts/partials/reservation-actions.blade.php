@if($payout->status === \App\Enums\SavingsPayoutStatus::Authorized)
    @if(auth()->user()->can('savings-payouts.process'))
        <section class="rounded-2xl border bg-white p-6">
            <h2 class="font-bold">Financial Reservation</h2>
            <p class="mt-2 text-sm text-slate-600">Reserve the authorized amount from customer savings liability to withdrawals payable. No funds will be transferred.</p>
            @if(app()->environment('local', 'testing') && config('payouts.financial_processing_enabled') && !config('payouts.settlement_enabled'))
                @if(in_array((int) auth()->id(), [(int) $payout->user_id, (int) $payout->assigned_to, (int) $payout->reviewed_by, (int) $payout->authorized_by], true))
                    <p class="mt-3 text-sm text-amber-800">A separate financial processing officer must reserve this payout.</p>
                @else
                    <div class="mt-4 rounded-lg bg-slate-50 p-4 text-sm">
                        <p>Debit 2001 — Customer Savings Liability: {{ $payout->currency }} {{ $payout->net_amount }}</p>
                        <p class="mt-2">Credit 2003 — Withdrawals Payable: {{ $payout->currency }} {{ $payout->net_amount }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.savings-payouts.reserve', $payout) }}" class="mt-4 space-y-4">
                        @csrf
                        <label class="flex gap-2 text-sm">
                            <input type="checkbox" name="confirm_reservation" value="1" required>
                            I confirm this internal reservation. It will not send money.
                        </label>
                        <button class="rounded-lg bg-emerald-700 px-4 py-2 text-white" type="submit">Approve &amp; Reserve Funds</button>
                    </form>
                @endif
            @else
                <p class="mt-3 text-sm text-slate-500">Reservation is disabled outside enabled development/testing environments.</p>
            @endif
        </section>
    @endif
@elseif($payout->status === \App\Enums\SavingsPayoutStatus::Approved)
    <section class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6">
        <h2 class="font-bold text-emerald-900">Funds Reserved — Awaiting Disbursement</h2>
        @if($posting = $payout->reservationPosting)
            <p class="mt-2 text-sm">Amount: {{ $posting->currency }} {{ $posting->amount }}</p>
            <p class="mt-2 break-all text-sm">Journal: {{ $posting->ledgerTransaction?->event_key }}</p>
            <p class="mt-2 text-sm">Reserved at: {{ $posting->posted_at?->timezone('Africa/Accra')->format('d M Y, h:i A') }}</p>
        @else
            <p class="mt-2 text-sm text-red-800">Missing reservation evidence. Investigate immediately.</p>
        @endif
        <p class="mt-3 text-sm">No transfer has been recorded. A manual test disbursement can be prepared below; settlement remains disabled.</p>
    </section>
@endif
