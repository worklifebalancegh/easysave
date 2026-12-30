@if(in_array($payout->status,[\App\Enums\SavingsPayoutStatus::Processing,\App\Enums\SavingsPayoutStatus::Settled],true))
    @php
        $d = $payout->activeDisbursement;
        $reservation = $payout->reservationPosting;
        $settlement = $payout->settlementPosting;
        $officer = auth()->user();
        $independent = !in_array((int) $officer->id, [(int) $payout->user_id,(int) $payout->assigned_to,(int) $payout->reviewed_by,(int) $payout->authorized_by,(int) $reservation?->posted_by,(int) $d?->prepared_by,(int) $d?->recorded_by],true);
        $enabled = app()->environment('local','testing') && config('payouts.financial_processing_enabled') && config('payouts.settlement_enabled');
    @endphp
    <section class="rounded-2xl border bg-white p-6 space-y-4">
        <h2 class="font-bold">Financial Settlement</h2>
        @if($payout->status === \App\Enums\SavingsPayoutStatus::Settled)
            @if($settlement && $d)
                <p class="rounded-lg bg-emerald-50 p-3 font-semibold text-emerald-800">Test payout settled in the ledger (no real transfer).</p>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">Amount</dt><dd>{{ $settlement->currency }} {{ $settlement->amount }}</dd></div>
                    <div><dt class="text-slate-500">Settlement officer</dt><dd>{{ $d->verifyingOfficer?->name }}</dd></div>
                    <div><dt class="text-slate-500">Transfer reference</dt><dd>{{ $d->external_reference }}</dd></div>
                    <div><dt class="text-slate-500">Settled at</dt><dd>{{ $payout->settled_at?->timezone('Africa/Accra')->format('d M Y, h:i A') }}</dd></div>
                    <div><dt class="text-slate-500">Journal</dt><dd class="break-all">{{ $settlement->ledgerTransaction?->event_key }}</dd></div>
                </dl>
                @if(app()->environment('local','testing') && ($officer->can('savings-payouts.process') || $officer->can('savings-payouts.settle')))
                    <a href="{{ route('admin.savings-payouts.disbursement.evidence',$payout) }}" class="text-sm text-blue-700 font-semibold">Download test transfer evidence</a>
                @endif
            @else
                <p class="text-red-700 text-sm">Missing settlement evidence. Investigate immediately.</p>
            @endif
        @elseif($d?->status === \App\Enums\PayoutDisbursementStatus::TransferRecorded)
            <p class="text-sm text-amber-900 bg-amber-50 rounded-lg p-3">Development simulation only. Verify synthetic evidence against the recorded instruction; do not treat it as an actual transfer.</p>
            @if($enabled && $independent && $officer->can('savings-payouts.settle') && !$officer->hasRole('customer'))
                <dl class="text-sm space-y-2">
                    <div>Expected amount: {{ $d->currency }} {{ $d->amount }}</div>
                    <div>Source: {{ $d->source_account_snapshot['account_name'] ?? '' }} · {{ $d->source_account_snapshot['masked_identifier'] ?? '' }}</div>
                    <div>Destination: {{ $d->destination_account_snapshot['provider_code'] ?? '' }} · {{ $d->destination_account_snapshot['masked_identifier'] ?? '' }}</div>
                </dl>
                <a href="{{ route('admin.savings-payouts.disbursement.evidence',$payout) }}" class="text-sm font-semibold text-blue-700">Download test evidence</a>
                <form method="POST" action="{{ route('admin.savings-payouts.settle',$payout) }}" class="space-y-3">
                    @csrf
                    <label class="block text-sm">Verified reference<input name="reference" required maxlength="191" value="{{ old('reference') }}" class="block w-full rounded-lg border-slate-300"></label>
                    <label class="block text-sm">Verified amount (GHS, two decimal places)<input name="amount" required inputmode="decimal" value="{{ old('amount') }}" placeholder="0.00" class="block w-full rounded-lg border-slate-300"></label>
                    <label class="block text-sm">Independent verification notes<textarea name="notes" required minlength="20" maxlength="1000" class="block w-full rounded-lg border-slate-300">{{ old('notes') }}</textarea></label>
                    <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm_evidence" value="1" required> I reviewed the test evidence, source, destination, reference and amount.</label>
                    <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm_simulation" value="1" required> I understand this posts synthetic settlement only and sends no money.</label>
                    <button class="rounded-lg bg-emerald-700 px-4 py-2 text-white" type="submit">Verify &amp; Settle Test Payout</button>
                </form>
            @else
                <p class="text-sm text-slate-600">Requires an independent settlement officer and enabled development settlement.</p>
            @endif
        @else
            <p class="text-sm text-slate-600">Settlement is blocked until a transfer is recorded. Held instructions cannot be settled.</p>
        @endif
    </section>
@endif
