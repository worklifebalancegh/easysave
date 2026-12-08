
<div class="overflow-hidden rounded-2xl border bg-white">

    <div class="p-5">

        <h3 class="text-lg font-bold">
            Contribution Schedule
        </h3>

        <p class="mt-1 text-sm text-slate-500">
            Track your expected and verified contributions.
        </p>

    </div>

    <div class="overflow-x-auto">

        <table class="min-w-full whitespace-nowrap text-left text-sm">

            <thead class="bg-slate-50 text-xs text-slate-500">
                <tr>
                    <th class="p-4">Period</th>
                    <th class="p-4">Due Date</th>
                    <th class="p-4">Expected</th>
                    <th class="p-4">Paid</th>
                    <th class="p-4">Remaining</th>
                    <th class="p-4">Status</th>
                </tr>
            </thead>

            <tbody class="divide-y">

                @forelse($schedules as $schedule)

                    @php
                        $remaining = bcsub(
                            (string) $schedule->expected_amount,
                            (string) $schedule->paid_amount,
                            2
                        );

                        $remaining = bccomp($remaining, '0', 2) > 0
                            ? $remaining
                            : '0.00';

                        $isPaid = bccomp($remaining, '0', 2) === 0;

                        $isPartial = bccomp(
                            (string) $schedule->paid_amount,
                            '0',
                            2
                        ) > 0;

                        $today = now('Africa/Accra')->toDateString();

                        $dueDate = $schedule->due_date->toDateString();

                        $isOverdue = !$isPaid
                            && $challenge->status->canSubmitPayment()
                            && $dueDate < $today;

                        $displayStatus = match(true) {
                            $isPaid => 'Paid',
                            !$challenge->status->canSubmitPayment()
                                => 'Unpaid',
                            $isOverdue => 'Overdue',
                            $isPartial => 'Partially Paid',
                            $dueDate === $today => 'Due Today',
                            default => 'Upcoming',
                        };

                        $displayClass = match($displayStatus) {
                            'Paid' => 'bg-emerald-50 text-emerald-700',
                            'Overdue' => 'bg-red-50 text-red-700',
                            'Due Today',
                            'Partially Paid' => 'bg-amber-50 text-amber-700',
                            default => 'bg-slate-100 text-slate-600',
                        };
                    @endphp

                    <tr class="hover:bg-slate-50">

                        <td class="p-4 font-semibold">
                            {{ $schedule->period_number }}
                        </td>

                        <td class="p-4">
                            {{ $schedule->due_date->format('d M Y') }}
                        </td>

                        <td class="p-4">
                            GHS {{ number_format($schedule->expected_amount, 2) }}
                        </td>

                        <td class="p-4 text-emerald-700">
                            GHS {{ number_format($schedule->paid_amount, 2) }}
                        </td>

                        <td class="p-4 font-semibold">
                            GHS {{ number_format($remaining, 2) }}
                        </td>

                        <td class="p-4">

                            <span class="rounded-full px-3 py-1
                                         text-xs font-semibold
                                         {{ $displayClass }}">

                                {{ $displayStatus }}

                            </span>

                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="6"
                            class="p-8 text-center text-slate-500">

                            No contribution schedule available.

                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    <div class="border-t p-4">
        {{ $schedules->links() }}
    </div>

</div>
