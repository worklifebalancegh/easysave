
<div class="space-y-6">

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

        @if($savingsSummary !== null)

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Active Challenges',
                'value' => $savingsSummary['active'],
                'description' => 'Currently active savings',
            ])

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Completed Challenges',
                'value' => $savingsSummary['completed'],
                'description' => 'Recorded completion status',
            ])

        @endif

        @if($paymentSummary !== null)

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Approved Payments',
                'value' => $paymentSummary['approved'],
            ])

            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Pending Payments',
                'value' => $paymentSummary['pending'],
                'description' => 'GHS ' . $money(
                    $paymentSummary['pending_amount']
                ) . ' awaiting processing',
            ])

        @endif

        @if($payoutSummary !== null)
            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Payout requests',
                'value' => $payoutSummary['total'],
                'description' => $payoutSummary['reserved_or_processing'] . ' approved or processing',
            ])
        @endif
        @if($supportSummary !== null)
            @include('admin.dashboard.partials.metric-card', [
                'label' => 'Open support tickets',
                'value' => $supportSummary['open'],
                'description' => $supportSummary['total'] . ' total tickets',
            ])
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-2">

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">Personal Information</h3>

            <dl class="mt-5 divide-y">

                @foreach([
                    'Full Name' => $customer->name,
                    'Email Address' => $customer->email,
                    'Phone Number' => $customer->phone,
                    'Occupation' =>
                        $customer->customerProfile?->occupation,
                    'City' => $customer->customerProfile?->city,
                    'Region' => $customer->customerProfile?->region,
                ] as $label => $value)

                    <div class="flex flex-wrap justify-between
                                gap-3 py-4 text-sm">

                        <dt class="text-slate-500">
                            {{ $label }}
                        </dt>

                        <dd class="break-all font-semibold">
                            {{ $value ?: 'Not provided' }}
                        </dd>

                    </div>

                @endforeach

            </dl>

        </section>

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="font-bold">Account Information</h3>

            <dl class="mt-5 divide-y">

                @foreach([
                    'Account Status' =>
                        ucfirst($customer->account_status),

                    'Email Verification' =>
                        $customer->email_verified_at
                            ? 'Verified'
                            : 'Unverified',

                    'Profile Completion' =>
                        $customer->customerProfile
                            ? 'Profile created'
                            : 'Incomplete',

                    'KYC Status' =>
                        ucfirst(
                            $customer->customerProfile?->kyc_status
                            ?? 'unverified'
                        ),

                    'Login Access' =>
                        $customer->is_active
                            ? 'Enabled'
                            : 'Disabled',

                    'Last Login' =>
                        $customer->last_login_at?->format('d M Y H:i')
                            ?? 'Not recorded',

                ] as $label => $value)

                    <div class="flex justify-between
                                gap-3 py-4 text-sm">

                        <dt class="text-slate-500">
                            {{ $label }}
                        </dt>

                        <dd class="font-semibold">
                            {{ $value }}
                        </dd>

                    </div>

                @endforeach

                @if($paymentSummary !== null)

                    <div class="flex justify-between
                                gap-3 py-4 text-sm">

                        <dt class="text-slate-500">
                            Last Approved Payment
                        </dt>

                        <dd class="font-semibold">

                            {{ $lastContribution
                                ? \Carbon\Carbon::parse(
                                    $lastContribution,
                                    'UTC'
                                )->timezone('Africa/Accra')
                                 ->format('d M Y H:i')
                                : 'No approved payments' }}

                        </dd>

                    </div>

                @endif

            </dl>

        </section>

    </div>

</div>
