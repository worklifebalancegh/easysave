
@if($allocations !== null)

    <section class="overflow-hidden rounded-2xl border bg-white">

        <div class="border-b p-6">

            <h3 class="font-bold">
                Contribution Allocation History
            </h3>

            <p class="mt-1 text-xs text-slate-500">

                Approved GHS payments allocated
                to this challenge's contribution schedule.

            </p>

        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full text-left text-sm">

                <thead class="bg-slate-50 text-xs text-slate-500">

                    <tr>
                        <th class="p-4">Payment</th>
                        <th class="p-4">Period</th>
                        <th class="p-4">Scheduled Date</th>
                        <th class="p-4">Allocated Amount</th>
                        <th class="p-4">Allocation Date</th>
                    </tr>

                </thead>

                <tbody class="divide-y">

                    @forelse($allocations as $allocation)

                        <tr>

                            <td class="p-4">

                                <a href="{{ route(
                                    'admin.payments.show',
                                    $allocation->payment_id
                                ) }}"
                                   class="font-semibold text-emerald-700">

                                    {{ $allocation->payment_code }}

                                </a>

                            </td>

                            <td class="p-4">
                                {{ $allocation->period_number }}
                            </td>

                            <td class="whitespace-nowrap p-4">

                                {{ \Carbon\Carbon::parse(
                                    $allocation->due_date
                                )->format('d M Y') }}

                            </td>

                            <td class="whitespace-nowrap p-4 font-bold">

                                GHS {{ number_format(
                                    $allocation->amount,
                                    2
                                ) }}

                            </td>

                            <td class="whitespace-nowrap p-4">

                                {{ \Carbon\Carbon::parse(
                                    $allocation->created_at,
                                    'UTC'
                                )->timezone('Africa/Accra')
                                 ->format('d M Y H:i') }}

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="5"
                                class="p-10 text-center text-slate-500">

                                No approved contribution allocations
                                have been recorded.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t p-5">
            {{ $allocations->links() }}
        </div>

    </section>

@endif
