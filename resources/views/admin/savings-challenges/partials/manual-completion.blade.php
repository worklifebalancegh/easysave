@php

    $checkLabels = [

        'scheduled_end_passed' =>
            'Scheduled end date has passed (Ghana time)',

        'challenge_active' =>
            'Challenge is active',

        'customer_account' =>
            'Customer account is eligible',

        'identity_verified' =>
            'Customer identity is verified',

        'identity_corrections_clear' =>
            'No pending identity corrections',

        'agreement_valid' =>
            'Savings agreement is valid',

        'target_funded' =>
            'Savings target is fully funded',

        'schedule_funded' =>
            'All scheduled contributions are fully paid',

        'no_pending_payments' =>
            'No pending payments',

        'approved_payments_match' =>
            'Approved payments match contributions',

        'allocations_match' =>
            'Payment allocations are consistent',

        'liability_matches' =>
            'Customer ledger balance is consistent',

        'no_blocking_payout' =>
            'No blocking payout request',

    ];

@endphp

@if(config('savings.manual_completion_enabled'))

    @can('savings-challenges.complete')

        @if(
            $challenge->status ===
            \App\Enums\SavingsChallengeStatus::Completed
        )

            <section class="rounded-2xl border
                            border-emerald-200
                            bg-emerald-50 p-6">

                <h2 class="font-bold text-emerald-800">
                    Challenge Completed
                </h2>

                <p class="mt-2 text-sm text-emerald-700">
                    This savings challenge has been completed.
                </p>

                @if($challenge->completed_at)

                    <p class="mt-2 text-sm text-emerald-700">

                        Completed on:

                        {{ $challenge->completed_at
                            ->timezone('Africa/Accra')
                            ->format('d M Y, h:i A') }}

                    </p>

                @endif

            </section>

        @elseif(!empty($completionAssessment))

            <section class="rounded-2xl border bg-white p-6">

                <h2 class="font-bold">
                    Manual Challenge Completion
                </h2>

                <p class="mt-2 text-sm text-slate-500">

                    Review the financial and operational
                    requirements before completing
                    this savings challenge.

                </p>

                {{-- Validation Errors --}}

                @if($errors->any())

                    <div class="mt-4 rounded-xl border
                                border-red-200 bg-red-50 p-4">

                        @foreach($errors->all() as $error)

                            <p class="text-sm text-red-700">
                                {{ $error }}
                            </p>

                        @endforeach

                    </div>

                @endif

                {{-- Financial Summary --}}

                <div class="mt-6 grid grid-cols-1
                            gap-4 sm:grid-cols-3">

                    <div class="rounded-xl border p-4">

                        <p class="text-xs text-slate-500">
                            Savings Target
                        </p>

                        <p class="mt-2 text-xl font-bold">

                            GHS {{ number_format(
                                $completionAssessment['target_amount'],
                                2
                            ) }}

                        </p>

                    </div>

                    <div class="rounded-xl border p-4">

                        <p class="text-xs text-slate-500">
                            Total Contributions
                        </p>

                        <p class="mt-2 text-xl font-bold">

                            GHS {{ number_format(
                                $completionAssessment['recorded_funding'],
                                2
                            ) }}

                        </p>

                    </div>

                    <div class="rounded-xl border p-4">

                        <p class="text-xs text-slate-500">
                            Ledger Balance
                        </p>

                        <p class="mt-2 text-xl font-bold">

                            GHS {{ number_format(
                                $completionAssessment['ledger_balance'],
                                2
                            ) }}

                        </p>

                    </div>

                </div>

                {{-- Completion Checks --}}

                <div class="mt-6">

                    <h3 class="font-semibold">
                        Completion Readiness
                    </h3>

                    <div class="mt-4 divide-y rounded-xl border">

                        @foreach(
                            $completionAssessment['checks']
                            as $check => $passed
                        )

                            <div class="flex items-center
                                        justify-between gap-4 p-3">

                                <p class="text-sm text-slate-700">

                                    {{ $checkLabels[$check] ?? $check }}

                                </p>

                                @if($passed)

                                    <span class="rounded-full
                                                 bg-emerald-100
                                                 px-3 py-1 text-xs
                                                 font-semibold
                                                 text-emerald-700">

                                        Passed

                                    </span>

                                @else

                                    <span class="rounded-full
                                                 bg-red-100
                                                 px-3 py-1 text-xs
                                                 font-semibold
                                                 text-red-700">

                                        Failed

                                    </span>

                                @endif

                            </div>

                        @endforeach

                    </div>

                </div>

                {{-- Completion Eligibility --}}

                @if($completionAssessment['eligible'])

                    <div class="mt-6 rounded-xl border
                                border-emerald-200
                                bg-emerald-50 p-4">

                        <p class="font-semibold text-emerald-800">

                            Eligible for Manual Completion

                        </p>

                        <p class="mt-2 text-sm text-emerald-700">

                            All required completion checks
                            have passed.

                        </p>

                    </div>

                    <form method="POST"
                          class="mt-6 space-y-5"
                          action="{{ route(
                              'admin.savings-challenges.complete',
                              $challenge
                          ) }}">

                        @csrf

                        <div>

                            <label for="completion_reason"
                                   class="text-sm font-semibold">

                                Reason for Manual Completion

                            </label>

                            <textarea
                                id="completion_reason"
                                name="reason"
                                rows="4"
                                minlength="20"
                                maxlength="1000"
                                required
                                class="mt-2 w-full rounded-xl
                                       border-slate-300"
                                placeholder="Explain why this challenge is being manually completed."
                            >{{ old('reason') }}</textarea>

                            @error('reason')

                                <p class="mt-1 text-xs text-red-600">
                                    {{ $message }}
                                </p>

                            @enderror

                        </div>

                        <label class="flex items-start gap-3
                                      rounded-xl border p-4">

                            <input type="checkbox"
                                   name="confirm_completion"
                                   value="1"
                                   required
                                   class="mt-1 rounded
                                          border-slate-300
                                          text-emerald-600">

                            <span class="text-sm text-slate-700">

                                I confirm that the savings
                                challenge has been fully funded
                                and all completion requirements
                                have been verified.

                            </span>

                        </label>

                        <button type="submit"
                                class="rounded-xl bg-emerald-700
                                       px-5 py-3 text-sm
                                       font-semibold text-white
                                       hover:bg-emerald-800">

                            Mark Challenge as Complete

                        </button>

                    </form>

                @else

                    <div class="mt-6 rounded-xl border
                                border-red-200 bg-red-50 p-4">

                        <p class="font-semibold text-red-800">

                            Challenge Completion Blocked

                        </p>

                        <p class="mt-2 text-sm text-red-700">

                            Resolve all failed checks before
                            completing this savings challenge.

                        </p>

                    </div>

                @endif

            </section>

        @endif

    @endcan

@endif
