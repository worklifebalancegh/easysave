@if(in_array($payout->status, [\App\Enums\SavingsPayoutStatus::Approved, \App\Enums\SavingsPayoutStatus::Processing], true))
    @php
        $d = $payout->activeDisbursement;
        $officer = auth()->user();
        $canProcess = $officer->can('savings-payouts.process') && !$officer->hasRole('customer')
            && !in_array((int) $officer->id, [(int) $payout->user_id, (int) $payout->assigned_to, (int) $payout->reviewed_by, (int) $payout->authorized_by], true);
        $enabled = app()->environment('local','testing') && config('payouts.financial_processing_enabled');
    @endphp
    <section class="rounded-2xl border bg-white p-6 space-y-4">
        <h2 class="font-bold">Manual Disbursement — Development Simulation</h2>
        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Use synthetic references and evidence only. No provider is called; no real money should be sent. Settlement is a separate test verification action.</p>
        @if($d)
            <dl class="grid gap-3 sm:grid-cols-2 text-sm">
                <div><dt class="text-slate-500">Instruction</dt><dd>{{ $d->reference }}</dd></div>
                <div><dt class="text-slate-500">Status</dt><dd class="font-semibold">{{ $d->status->label() }}</dd></div>
                <div><dt class="text-slate-500">Amount</dt><dd>{{ $d->currency }} {{ $d->amount }}</dd></div>
                <div><dt class="text-slate-500">Source</dt><dd>{{ $d->source_account_snapshot['account_name'] ?? 'Unavailable' }} · {{ $d->source_account_snapshot['masked_identifier'] ?? '' }}</dd></div>
                <div><dt class="text-slate-500">Destination</dt><dd>{{ $d->destination_account_snapshot['provider_code'] ?? '' }} · {{ $d->destination_account_snapshot['masked_identifier'] ?? '' }}</dd></div>
                <div><dt class="text-slate-500">Assigned processor</dt><dd>{{ $d->preparingOfficer?->name }}</dd></div>
                @if($d->external_reference)
                    <div><dt class="text-slate-500">Recorded transfer reference</dt><dd class="break-all">{{ $d->external_reference }}</dd></div>
                    <div><dt class="text-slate-500">Recorded by</dt><dd>{{ $d->recordingOfficer?->name }}</dd></div>
                @endif
            </dl>
            @if($d->evidence_path && app()->environment('local','testing') && ($officer->can('savings-payouts.process') || $officer->can('savings-payouts.settle')))
                <a class="text-sm font-semibold text-blue-700" href="{{ route('admin.savings-payouts.disbursement.evidence', $payout) }}">Download recorded evidence</a>
            @endif
            @if($d->status === \App\Enums\PayoutDisbursementStatus::Uncertain)
                <p class="text-sm text-amber-800 font-semibold">Held for investigation. Do not retry or settle. Independent reversal below is available only with verified no-transfer evidence and no recorded transfer.</p>
            @elseif($enabled && $canProcess && (int) $d->prepared_by === (int) $officer->id)
                @if($d->status === \App\Enums\PayoutDisbursementStatus::Prepared)
                    <form method="POST" action="{{ route('admin.savings-payouts.disbursement.start',$payout) }}" class="space-y-3">
                        @csrf
                        <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> I confirm this simulated transfer and source/destination.</label>
                        <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-white">Start Test Transfer</button>
                    </form>
                @elseif($d->status === \App\Enums\PayoutDisbursementStatus::InProgress)
                    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.savings-payouts.disbursement.record',$payout) }}" class="space-y-3">
                        @csrf
                        <label class="block text-sm">Synthetic transfer reference<input name="external_reference" required maxlength="191" class="block w-full rounded-lg border-slate-300" value="{{ old('external_reference') }}"></label>
                        <label class="block text-sm">Test evidence (PDF, JPG or PNG, max 10 MB)<input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png" required class="block w-full"></label>
                        <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> This is test evidence only; no money was sent.</label>
                        <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-white">Record Test Transfer</button>
                    </form>
                @elseif($d->status === \App\Enums\PayoutDisbursementStatus::TransferRecorded)
                    <p class="text-sm font-semibold text-emerald-800">Evidence recorded. Awaiting independent settlement verification.</p>
                @endif
                @if(in_array($d->status, [\App\Enums\PayoutDisbursementStatus::Prepared, \App\Enums\PayoutDisbursementStatus::InProgress, \App\Enums\PayoutDisbursementStatus::TransferRecorded], true))
                    <form method="POST" action="{{ route('admin.savings-payouts.disbursement.hold',$payout) }}" class="space-y-3 border-t pt-4">
                        @csrf
                        <label class="block text-sm">Reason for uncertain outcome<textarea name="notes" required minlength="10" maxlength="1000" class="block w-full rounded-lg border-slate-300"></textarea></label>
                        <button type="submit" class="rounded-lg bg-amber-700 px-4 py-2 text-white">Hold Instruction</button>
                    </form>
                @endif
            @endif
        @elseif($payout->status === \App\Enums\SavingsPayoutStatus::Approved && $enabled && $canProcess)
            @if($sourceAccounts->isEmpty())
                <p class="text-sm text-amber-800">No active verified GHS source account of the destination's type is available.</p>
            @else
                <form method="POST" action="{{ route('admin.savings-payouts.disbursement.prepare',$payout) }}" class="space-y-3">
                    @csrf
                    <label class="block text-sm">Source financial account<select name="source_account_id" required class="block w-full rounded-lg border-slate-300">
                        <option value="">Select source account</option>
                        @foreach($sourceAccounts as $source)
                            <option value="{{ $source->id }}">{{ $source->account_name }} · {{ $source->account_identifier_masked }}</option>
                        @endforeach
                    </select></label>
                    <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> Prepare one test instruction using the original verified destination.</label>
                    <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-white">Prepare Test Disbursement</button>
                </form>
            @endif
        @else
            <p class="text-sm text-slate-600">Disbursement actions are not available for your account or environment.</p>
        @endif
    </section>
@endif
