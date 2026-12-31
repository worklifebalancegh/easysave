<div class="space-y-5">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach(['Total requests' => 'total', 'Awaiting review or authorization' => 'in_review', 'Approved or processing' => 'reserved_or_processing', 'Settled (test)' => 'settled'] as $label => $key)
            @include('admin.dashboard.partials.metric-card', ['label' => $label, 'value' => $payoutSummary[$key]])
        @endforeach
    </div>
    <section class="overflow-hidden rounded-2xl border bg-white">
        <div class="p-5">
            <h3 class="font-bold">Customer payout history</h3>
            <p class="mt-1 text-sm text-slate-500">Request amounts and workflow statuses, not available funds. {{ $payoutSummary['exception'] }} request(s) recorded in exception status.</p>
            <form method="GET" action="{{ route('admin.customers.show', $customer) }}" class="mt-4 flex flex-wrap items-end gap-3">
                <input name="tab" type="hidden" value="payouts">
                <div><label for="payout_status" class="mb-1 block text-xs font-semibold">Payout status</label>
                    <select id="payout_status" name="payout_status" class="rounded-lg border-slate-300 text-sm">
                        <option value="">All payouts</option>
                        @foreach(\App\Enums\SavingsPayoutStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(($filters['payout_status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Apply</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-500"><tr>
                    <th scope="col" class="p-4">Reference / Requested</th>
                    <th scope="col" class="p-4">Challenge</th>
                    <th scope="col" class="p-4">Net request</th>
                    <th scope="col" class="p-4">Status</th>
                    <th scope="col" class="p-4">Assigned officer</th>
                    <th scope="col" class="p-4">Action</th>
                </tr></thead>
                <tbody class="divide-y">
                    @forelse($payouts as $payout)
                        @php
                            $statusLabel = match(true) {
                                $payout->activeDisbursement?->status?->value === 'uncertain' => 'On hold — transfer outcome uncertain',
                                $payout->status->value === 'settled' => 'Settled — test only',
                                $payout->status->value === 'approved' => 'Approved — funds reserved',
                                default => $payout->status->label(),
                            };
                        @endphp
                        <tr>
                            <td class="p-4"><p class="font-semibold">{{ $payout->reference }}</p><p class="mt-1 text-xs text-slate-500">{{ $payout->requested_at?->timezone('Africa/Accra')->format('d M Y H:i') ?? '—' }}</p></td>
                            <td class="p-4">{{ $payout->challenge?->name ?? '—' }}<p class="text-xs text-slate-500">{{ $payout->challenge?->challenge_code }}</p></td>
                            <td class="whitespace-nowrap p-4 font-bold">GHS {{ $money($payout->net_amount) }}</td>
                            <td class="p-4">{{ $statusLabel }}</td>
                            <td class="p-4">{{ $payout->assignedOfficer?->name ?? 'Unassigned' }}</td>
                            <td class="p-4"><a href="{{ route('admin.savings-payouts.show', $payout) }}" class="font-semibold text-emerald-700">View payout</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-slate-500">No matching payout requests.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($payouts->hasPages())<div class="border-t p-4">{{ $payouts->links() }}</div>@endif
    </section>
</div>
