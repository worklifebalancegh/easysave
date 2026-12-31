<section id="payouts" class="scroll-mt-4 rounded-2xl border bg-white p-5 sm:p-6">
    <h2 class="text-lg font-bold">Maturity &amp; payouts</h2>
    <dl class="mt-5 grid gap-4 sm:grid-cols-2">
        <div>
            <dt class="text-xs text-slate-500">Final scheduled contribution</dt>
            <dd class="mt-1 font-semibold">{{ $challenge->end_date?->format('d M Y') ?? 'Not set' }}</dd>
        </div>
        <div>
            <dt class="text-xs text-slate-500">Confirmed contractual maturity date</dt>
            <dd class="mt-1 font-semibold">
                {{ $state['maturity_confirmed'] ? $challenge->maturity->maturity_date->format('d M Y') : 'Awaiting confirmation' }}
            </dd>
        </div>
    </dl>

    <div class="mt-5 rounded-xl bg-slate-50 p-4 text-sm text-slate-700">
        @if($blockingPayout)
            <p class="font-semibold">A payout is already recorded for this challenge.</p>
            <a href="{{ route('customer.payouts.show', $blockingPayout) }}" class="mt-2 inline-block font-semibold text-emerald-700">Track payout {{ $blockingPayout->reference }}</a>
        @elseif($hasBlockingPayout)
            <p class="font-semibold">Payout review is required.</p>
            <p class="mt-1">Contact customer support before requesting another payout.</p>
        @elseif(in_array($challenge->status->value, ['pending', 'rejected', 'cancelled', 'suspended'], true))
            <p>This challenge is not currently in a payout assessment state.</p>
        @elseif(!$state['maturity_confirmed'])
            <p>The contractual maturity date is awaiting confirmation against the accepted agreement.</p>
        @elseif(!$state['target_reached'])
            <p>The savings target has not yet been reached. See funding progress and the recorded schedule above.</p>
        @elseif($challenge->status->value !== 'completed')
            <p>The savings target has been reached. Completion must be recorded before payout assessment.</p>
        @elseif(!$state['maturity_reached'])
            <p>Payout assessment can begin only after the confirmed maturity day has ended.</p>
        @elseif(!$state['can_assess'])
            <p>Additional account, schedule, payment or availability checks remain. View payout information or contact support.</p>
        @else
            <p>The recorded completion and maturity conditions are met. Continue to the existing payout assessment for full financial and identity checks.</p>
            <a href="{{ route('customer.payouts.create', $challenge) }}" class="mt-4 inline-block rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Assess payout</a>
        @endif
    </div>
    <a href="{{ route('customer.payouts.index') }}" class="mt-4 inline-block text-sm font-semibold text-emerald-700">View all my payouts</a>
</section>
