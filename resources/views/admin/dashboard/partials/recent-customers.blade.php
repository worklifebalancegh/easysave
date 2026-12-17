
<section class="overflow-hidden rounded-2xl
                border border-slate-200 bg-white shadow-sm">

    <div class="flex items-center justify-between
                gap-3 border-b border-slate-100 p-6">

        <div>

            <h3 class="font-bold text-slate-900">
                Recent Customers
            </h3>

            <p class="mt-1 text-xs text-slate-500">
                Latest customer registrations
            </p>

        </div>

        <a href="{{ route('admin.customers.index') }}"
           class="text-sm font-semibold text-emerald-700">

            View All &rarr;

        </a>

    </div>

    <div class="overflow-x-auto">

        <table class="min-w-full text-left text-sm">

            <thead class="bg-slate-50 text-xs text-slate-500">

                <tr>
                    <th class="px-5 py-4">Customer</th>
                    <th class="px-5 py-4">Account Status</th>
                    <th class="px-5 py-4">KYC Status</th>
                    <th class="px-5 py-4">Registered</th>
                    <th class="px-5 py-4">Action</th>
                </tr>

            </thead>

            <tbody class="divide-y divide-slate-100">

                @forelse($recentCustomers as $customer)

                    <tr>

                        <td class="px-5 py-4">

                            <p class="font-semibold text-slate-900">
                                {{ $customer->name }}
                            </p>

                            <p class="text-xs text-slate-500">
                                {{ $customer->email }}
                            </p>

                        </td>

                        <td class="px-5 py-4">

                            <span class="rounded-full bg-slate-100
                                         px-3 py-1 text-xs capitalize">

                                {{ $customer->account_status }}

                            </span>

                        </td>

                        <td class="px-5 py-4">

                            <span class="rounded-full px-3 py-1
                                         text-xs capitalize
                                {{ $customer->customerProfile?->kyc_status
                                    === 'verified'
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : 'bg-slate-100 text-slate-600' }}">

                                {{ $customer->customerProfile?->kyc_status
                                    ?? 'unverified' }}

                            </span>

                        </td>

                        <td class="whitespace-nowrap px-5 py-4">

                            {{ $customer->created_at
                                ->timezone('Africa/Accra')
                                ->format('d M Y') }}

                        </td>

                        <td class="px-5 py-4">

                            <a href="{{ route(
                                'admin.customers.show',
                                $customer
                            ) }}"
                               class="font-semibold text-emerald-700">

                                View

                            </a>

                        </td>

                    </tr>

                @empty

                    <tr>

                        <td colspan="5"
                            class="px-5 py-8 text-center
                                   text-slate-500">

                            No customer registrations found.

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

</section>
