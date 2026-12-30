@if(in_array($payout->status,[\App\Enums\SavingsPayoutStatus::Approved,\App\Enums\SavingsPayoutStatus::Processing,\App\Enums\SavingsPayoutStatus::Failed],true))
    @php
        $d=$payout->activeDisbursement;
        $reservation=$payout->reservationPosting;
        $reversal=$payout->reservationReversalPosting;
        $officer=auth()->user();
        $enabled=app()->environment('local','testing') && config('payouts.financial_processing_enabled') && config('payouts.settlement_enabled');
        $independent=!in_array((int)$officer->id,[(int)$payout->user_id,(int)$payout->assigned_to,(int)$payout->reviewed_by,(int)$payout->authorized_by,(int)$reservation?->posted_by,(int)$d?->prepared_by,(int)$d?->recorded_by],true);
        $eligible=($payout->status === \App\Enums\SavingsPayoutStatus::Approved && !$d) ||
            ($payout->status === \App\Enums\SavingsPayoutStatus::Processing && $d
                && in_array($d->status,[\App\Enums\PayoutDisbursementStatus::Prepared,\App\Enums\PayoutDisbursementStatus::Uncertain],true)
                && \App\Services\Finance\PayoutReversalJournalIntegrityService::noRecordedTransfer($d));
    @endphp
    <section class="rounded-2xl border bg-white p-6 space-y-4">
        <h2 class="font-bold">Reservation Reversal</h2>
        @if($payout->status === \App\Enums\SavingsPayoutStatus::Failed)
            @if($reversal)
                <p class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">Test reservation reversed. {{ $reversal->currency }} {{ $reversal->amount }} restored to savings liability. A new payout may be requested if eligible.</p>
                <p class="text-sm break-all">Reversal journal: {{ $reversal->ledgerTransaction?->event_key }}</p>
                @if(app()->environment('local','testing') && ($officer->can('savings-payouts.settle') || $officer->can('savings-payouts.process')))
                    <a href="{{ route('admin.savings-payouts.reversal-evidence',$payout) }}" class="text-sm font-semibold text-blue-700">Download reversal evidence</a>
                @endif
            @else
                <p class="text-red-700 text-sm">Missing reversal posting. Investigate immediately.</p>
            @endif
        @elseif($eligible && $reservation && $enabled && $independent && $officer->can('savings-payouts.settle') && !$officer->hasRole('customer'))
            <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Development simulation only. Reverse only when independently confirmed no transfer occurred. Missing transfer reference is not proof. Use synthetic evidence.</p>
            <p class="text-sm">Debit 2003 — Withdrawals Payable; credit 2001 — Customer Savings Liability: {{ $payout->currency }} {{ $payout->net_amount }}.</p>
            <form method="POST" enctype="multipart/form-data" action="{{ route('admin.savings-payouts.reverse-reservation',$payout) }}" class="space-y-3">
                @csrf
                <label class="block text-sm">Independent no-transfer reference<input name="reference" required maxlength="191" value="{{ old('reference') }}" class="block w-full rounded-lg border-slate-300"></label>
                <label class="block text-sm">Synthetic no-transfer proof (PDF/JPG/PNG, max 10 MB)<input type="file" name="proof" accept=".pdf,.jpg,.jpeg,.png" required class="block w-full"></label>
                <label class="block text-sm">Verification notes<textarea name="notes" required minlength="20" maxlength="1000" class="block w-full rounded-lg border-slate-300">{{ old('notes') }}</textarea></label>
                <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm_no_transfer" value="1" required> I independently confirmed from the supplied test evidence that no transfer occurred.</label>
                <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm_simulation" value="1" required> I understand this restores synthetic savings liability and does not send or refund money externally.</label>
                <button type="submit" class="rounded-lg bg-amber-700 px-4 py-2 text-white">Verify &amp; Reverse Test Reservation</button>
            </form>
        @else
            <p class="text-sm text-slate-600">Reversal requires an enabled independent officer, a reserved payout or prepared/held instruction, and proof no transfer occurred. Recorded transfers and unsettled in-progress instructions remain blocked.</p>
        @endif
    </section>
@endif
