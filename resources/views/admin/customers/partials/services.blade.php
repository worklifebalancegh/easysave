
<section class="rounded-2xl border bg-white p-6">

    <h3 class="font-bold">Customer Services</h3>

    <p class="mt-1 text-sm text-slate-500">

        Access the administrative services available
        under your assigned permissions.

    </p>

    <div class="mt-6 grid gap-4 md:grid-cols-2">

        @canany([
            'customers.approve',
            'customers.reject',
            'kyc.review',
            'kyc.documents.view',
        ])

            <a href="{{ route(
                'admin.customers.review',
                $customer
            ) }}"
               class="rounded-2xl border p-5 hover:bg-slate-50">

                <h4 class="font-bold">
                    Account & Identity Review
                </h4>

                <p class="mt-2 text-sm text-slate-500">

                    Review account status, KYC documents
                    and historical review decisions.

                </p>

                <span class="mt-4 inline-block text-sm
                             font-semibold text-emerald-700">

                    Open Review &rarr;

                </span>

            </a>

        @endcanany

        @php
            $services = [
                [
                    'title' => 'Customer Financial Balances',
                    'description' =>
                        'Open the general financial balance management module.',
                    'permission' =>
                        'finance.customer-balances.view',
                    'route' => 'admin.finance.customers',
                ],
                [
                    'title' => 'Payout Accounts',
                    'description' =>
                        'Review registered withdrawal destinations.',
                    'permission' =>
                        'customer-payout-accounts.view',
                    'route' => 'admin.payout-accounts.index',
                    'params' => ['customer_id' => $customer->id],
                ],
                [
                    'title' => 'Customer Support',
                    'description' =>
                        'Manage customer enquiries and complaints.',
                    'permission' => 'support.tickets.view',
                    'route' => 'admin.customers.show',
                    'params' => ['customer' => $customer, 'tab' => 'support'],
                ],
                [
                    'title' => 'Beneficiary Nominations',
                    'description' => 'Review current and historical beneficiary records.',
                    'permission' => 'customer-beneficiaries.view',
                    'route' => 'admin.customers.beneficiaries.index',
                    'params' => ['customer' => $customer],
                ],
                [
                    'title' => 'Payout Requests',
                    'description' => 'Review this customer’s payout history and transfer status.',
                    'permission' => 'savings-payouts.view',
                    'route' => 'admin.customers.show',
                    'params' => ['customer' => $customer, 'tab' => 'payouts'],
                ],
            ];
        @endphp

        @foreach($services as $service)

            @if(
                auth()->user()->can($service['permission'])
                && \Illuminate\Support\Facades\Route::has(
                    $service['route']
                )
            )

                <a href="{{ route($service['route'], $service['params'] ?? []) }}"
                   class="rounded-2xl border p-5 hover:bg-slate-50">

                    <h4 class="font-bold">
                        {{ $service['title'] }}
                    </h4>

                    <p class="mt-2 text-sm text-slate-500">
                        {{ $service['description'] }}
                    </p>

                    <span class="mt-4 inline-block text-sm
                                 font-semibold text-emerald-700">

                        Open Management Module &rarr;

                    </span>

                </a>

            @endif

        @endforeach

    </div>

</section>

@include('admin.customers.partials.restrictions')
