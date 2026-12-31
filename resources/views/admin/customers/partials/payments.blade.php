
<div class="space-y-6">

    <div class="grid gap-4 sm:grid-cols-3">

        @foreach([
            'Approved Payments' => 'approved',
            'Pending Payments' => 'pending',
            'Rejected Payments' => 'rejected',
        ] as $label => $key)

            @include('admin.dashboard.partials.metric-card', [
                'label' => $label,
                'value' => $paymentSummary[$key],
            ])

        @endforeach

    </div>

    <section class="overflow-hidden rounded-2xl border bg-white">

        <div class="border-b p-5">

            <h3 class="font-bold">Payment History</h3>

            <p class="mt-1 text-xs text-slate-500">
                GHS payment submissions linked to this customer and their challenge.
            </p>

            <form method="GET" action="{{ route('admin.customers.show', $customer) }}" class="mt-4 flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="payments">
                <div><label for="payment_status" class="mb-1 block text-xs font-semibold">Payment status</label>
                    <select id="payment_status" name="payment_status" class="rounded-lg border-slate-300 text-sm">
                        <option value="">All payments</option>
                        @foreach(['approved', 'pending', 'rejected'] as $status)
                            <option value="{{ $status }}" @selected(($filters['payment_status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Apply</button>
            </form>
        </div>

        <div class="overflow-x-auto">

            <table class="min-w-full text-left text-sm">

                <thead class="bg-slate-50 text-xs text-slate-500">

                    <tr>
                        <th class="p-4">Payment</th>
                        <th class="p-4">Challenge</th>
                        <th class="p-4">Amount</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Submitted</th>
                        <th class="p-4">Action</th>
                    </tr>

                </thead>

                <tbody class="divide-y">

                    @forelse($payments as $payment)

                        <tr>

                            <td class="p-4 font-semibold">
                                {{ $payment->payment_code
                                    ?? '#' . $payment->id }}
                            </td>

                            <td class="p-4">
                                {{ $payment->challenge?->name
                                    ?? 'Challenge #' .
                                        $payment->savings_challenge_id }}
                            </td>

                            <td class="whitespace-nowrap p-4 font-bold">

                                GHS {{ $money($payment->amount) }}

                            </td>

                            <td class="p-4">

                                <span class="rounded-full px-3 py-1
                                             text-xs capitalize
                                    {{ match($payment->status) {
                                        'approved' =>
                                            'bg-emerald-50 text-emerald-700',
                                        'pending' =>
                                            'bg-amber-50 text-amber-700',
                                        'rejected' =>
                                            'bg-red-50 text-red-700',
                                        default =>
                                            'bg-slate-100 text-slate-600',
                                    } }}">

                                    {{ $payment->status }}

                                </span>

                            </td>

                            <td class="whitespace-nowrap p-4">

                                {{ $payment->submitted_at
                                    ?->format('d M Y H:i') ?? '—' }}

                            </td>

                            <td class="p-4">

                                <a href="{{ route(
                                    'admin.payments.show',
                                    $payment
                                ) }}"
                                   class="font-semibold text-emerald-700">

                                    View Payment

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="6"
                                class="p-10 text-center text-slate-500">

                                No payment records found.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t p-5">
            {{ $payments->links() }}
        </div>

    </section>

</div>
