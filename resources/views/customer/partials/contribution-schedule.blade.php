<section id="schedule" class="scroll-mt-4 overflow-hidden rounded-2xl border bg-white">
    <div class="p-5">
        <h2 class="text-lg font-bold">Contribution schedule</h2>
        <p class="mt-1 text-sm text-slate-500">Recorded instalments as of {{ \Carbon\Carbon::parse($today)->format('d M Y') }}. Pending claims are not recorded as paid.</p>
        <dl class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl bg-slate-50 p-3">
                <dt class="text-xs text-slate-500">Fully paid instalments</dt>
                <dd class="mt-1 font-bold">{{ $scheduleSummary['paid'] }} of {{ $scheduleSummary['total'] }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3">
                <dt class="text-xs text-slate-500">Recorded paid</dt>
                <dd class="mt-1 break-words font-bold">GHS {{ number_format($scheduleSummary['recorded_paid'], 2) }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3">
                <dt class="text-xs text-slate-500">Outstanding instalments</dt>
                <dd class="mt-1 break-words font-bold">GHS {{ number_format($scheduleSummary['remaining'], 2) }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 p-3">
                <dt class="text-xs text-slate-500">Overdue</dt>
                <dd class="mt-1 break-words font-bold text-amber-700">GHS {{ number_format($scheduleSummary['overdue_amount'], 2) }}</dd>
                <p class="text-xs text-slate-500">{{ $scheduleSummary['overdue_count'] }} instalment(s)</p>
            </div>
        </dl>
        <form method="GET" action="{{ route('customer.savings.show', $challenge) }}#schedule" class="mt-5 flex flex-wrap items-end gap-3">
            <input type="hidden" name="payment_status" value="{{ $paymentFilter }}">
            <div>
                <label for="schedule_status" class="mb-1 block text-xs font-semibold">Filter schedule</label>
                <select id="schedule_status" name="schedule_status" class="rounded-lg border-slate-300 text-sm">
                    @foreach(['all' => 'All instalments', 'paid' => 'Paid', 'outstanding' => 'Outstanding', 'overdue' => 'Overdue'] as $value => $label)
                        @if($value !== 'overdue' || $challenge->status->canSubmitPayment() || $scheduleFilter === 'overdue')
                            <option value="{{ $value }}" @selected($scheduleFilter === $value)>{{ $label }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Apply</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full whitespace-nowrap text-left text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500">
                <tr>
                    <th scope="col" class="p-4">Period</th>
                    <th scope="col" class="p-4">Due date</th>
                    <th scope="col" class="p-4">Expected</th>
                    <th scope="col" class="p-4">Recorded paid</th>
                    <th scope="col" class="p-4">Outstanding</th>
                    <th scope="col" class="p-4">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($schedules as $schedule)
                    @php
                        $displayStatus = $scheduleStatuses[$schedule->id];
                        $displayClass = match($displayStatus) {
                            'Paid' => 'bg-emerald-50 text-emerald-700',
                            'Requires review', 'Overdue' => 'bg-red-50 text-red-700',
                            'Due today', 'Partially paid' => 'bg-amber-50 text-amber-700',
                            default => 'bg-slate-100 text-slate-600',
                        };
                    @endphp
                    <tr>
                        <td class="p-4 font-semibold">{{ $schedule->period_number }}</td>
                        <td class="p-4">{{ $schedule->due_date->format('d M Y') }}</td>
                        <td class="p-4">GHS {{ number_format($schedule->expected_amount, 2) }}</td>
                        <td class="p-4">GHS {{ number_format($schedule->paid_amount, 2) }}</td>
                        <td class="p-4 font-semibold">GHS {{ number_format($schedule->outstanding_amount, 2) }}</td>
                        <td class="p-4"><span class="rounded-full px-3 py-1 text-xs font-semibold {{ $displayClass }}">{{ $displayStatus }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-8 text-center text-slate-500">No instalments match this filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($schedules->hasPages())
        <div class="border-t p-4">{{ $schedules->links() }}</div>
    @endif
</section>
