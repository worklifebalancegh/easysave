@php
    use App\Enums\SavingsPayoutStatus as Status;

    $officer = auth()->user();

    $isAssignedOfficer =
        (int) $payout->assigned_to === (int) $officer->id;

    $isIndependentOfficer =
        (int) $payout->assigned_to !== (int) $officer->id
        && (int) $payout->reviewed_by !== (int) $officer->id;
@endphp

@if(config('payouts.review_enabled'))

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="font-bold">
            Administrative Payout Actions
        </h2>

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

        {{-- ======================================
            1. CLAIM PAYOUT
        ======================================= --}}

        @if($payout->status === Status::Requested)

            @can('savings-payouts.review')

                @if(is_null($payout->assigned_to))

                    <div class="mt-4 rounded-xl
                                bg-amber-50 p-4">

                        <p class="font-semibold text-amber-800">
                            Awaiting Officer Assignment
                        </p>

                        <p class="mt-2 text-sm text-amber-700">
                            Start the review to assign this
                            payout request to yourself.
                        </p>

                    </div>

                    <form method="POST"
                          class="mt-5"
                          action="{{ route(
                              'admin.savings-payouts.claim',
                              $payout
                          ) }}">

                        @csrf

                        <button type="submit"
                                class="rounded-xl bg-emerald-700
                                       px-5 py-3 text-sm
                                       font-semibold text-white
                                       hover:bg-emerald-800">

                            Start Payout Review

                        </button>

                    </form>

                @endif

            @endcan

        {{-- ======================================
            2. REVIEW AND RECOMMEND APPROVAL
        ======================================= --}}

        @elseif($payout->status === Status::UnderReview)

            @if($isAssignedOfficer)

                @can('savings-payouts.review')

                    <div class="mt-4 rounded-xl bg-blue-50 p-4">

                        <p class="font-semibold text-blue-800">
                            Payout Under Review
                        </p>

                        <p class="mt-2 text-sm text-blue-700">
                            You are the assigned review officer.
                            Complete the verification checklist
                            before recommending this payout
                            for approval.
                        </p>

                    </div>

                    <form method="POST"
                          class="mt-6 space-y-6"
                          action="{{ route(
                              'admin.savings-payouts.recommend',
                              $payout
                          ) }}">

                        @csrf

                        <div>

                            <h3 class="font-semibold">
                                Payout Verification Checklist
                            </h3>

                            <div class="mt-4 space-y-3">

                                @foreach(
                                    config(
                                        'payouts.review_checklist',
                                        []
                                    ) as $key => $label
                                )

                                    <label class="flex items-start
                                                  gap-3 rounded-xl
                                                  border p-4">

                                        <input type="checkbox"
                                               name="checklist[]"
                                               value="{{ $key }}"
                                               @checked(in_array(
                                                   $key,
                                                   old('checklist', [])
                                               ))
                                               required
                                               class="mt-1 rounded
                                                      border-slate-300
                                                      text-emerald-600">

                                        <span class="text-sm
                                                     text-slate-700">

                                            {{ $label }}

                                        </span>

                                    </label>

                                @endforeach

                            </div>

                        </div>

                        <div>

                            <label class="text-sm font-semibold">
                                Review Remarks
                            </label>

                            <textarea name="remarks"
                                      rows="4"
                                      minlength="20"
                                      maxlength="3000"
                                      required
                                      class="mt-2 w-full rounded-xl
                                             border-slate-300"
                                      placeholder="Provide details of your verification and recommendation.">{{ old('remarks') }}</textarea>

                        </div>

                        <button type="submit"
                                class="rounded-xl bg-emerald-700
                                       px-5 py-3 text-sm
                                       font-semibold text-white
                                       hover:bg-emerald-800">

                            Recommend Payout for Approval

                        </button>

                    </form>

                @endcan

            @else

                <div class="mt-4 rounded-xl bg-slate-50 p-4">

                    <p class="text-sm text-slate-600">

                        This payout is currently assigned to

                        <strong>
                            {{ $payout->assignedOfficer?->name
                                ?? 'Another officer' }}
                        </strong>.

                        Only the assigned officer can submit
                        the review recommendation.

                    </p>

                </div>

            @endif

        {{-- ======================================
            3. INDEPENDENT AUTHORIZATION
        ======================================= --}}

        @elseif($payout->status === Status::Reviewed)

            <div class="mt-4 rounded-xl bg-blue-50 p-4">

                <p class="font-semibold text-blue-800">
                    Awaiting Payout Authorization
                </p>

                <p class="mt-2 text-sm text-blue-700">

                    This payout has been reviewed and
                    recommended for approval.

                    An independent approval officer must
                    authorize the payout.

                </p>

            </div>

            @can('savings-payouts.approve')

                @if($isIndependentOfficer)

                    <form method="POST"
                          class="mt-6 space-y-5"
                          action="{{ route(
                              'admin.savings-payouts.authorize',
                              $payout
                          ) }}">

                        @csrf

                        <div class="rounded-xl border p-4">

                            <p class="text-sm text-slate-500">
                                Net Payout Amount
                            </p>

                            <p class="mt-2 text-2xl font-bold">

                                {{ $payout->currency }}

                                {{ number_format(
                                    $payout->net_amount,
                                    2
                                ) }}

                            </p>

                        </div>

                        <div>

                            <label class="text-sm font-semibold">
                                Authorization Remarks
                            </label>

                            <textarea name="remarks"
                                      rows="4"
                                      minlength="20"
                                      maxlength="3000"
                                      required
                                      class="mt-2 w-full rounded-xl
                                             border-slate-300"
                                      placeholder="Provide your independent authorization remarks.">{{ old('remarks') }}</textarea>

                        </div>

                        <label class="flex items-start gap-3
                                      rounded-xl border p-4">

                            <input type="checkbox"
                                   name="confirm_authorization"
                                   value="1"
                                   required
                                   class="mt-1 rounded
                                          border-slate-300
                                          text-emerald-600">

                            <span class="text-sm text-slate-700">

                                I confirm that I have independently
                                reviewed the payout request and
                                authorize it to proceed to the
                                financial processing stage.

                            </span>

                        </label>

                        <button type="submit"
                                class="rounded-xl bg-emerald-700
                                       px-5 py-3 text-sm
                                       font-semibold text-white
                                       hover:bg-emerald-800">

                            Authorize Payout

                        </button>

                    </form>

                @else

                    <div class="mt-4 rounded-xl bg-amber-50 p-4">

                        <p class="text-sm text-amber-800">

                            You participated in the review of
                            this payout and cannot authorize it.

                            A different approval officer is required.

                        </p>

                    </div>

                @endif

            @endcan

        {{-- ======================================
            4. AUTHORIZED
        ======================================= --}}

        @elseif($payout->status === Status::Authorized)

            <div class="mt-4 rounded-xl border
                        border-emerald-200 bg-emerald-50 p-5">

                <p class="font-semibold text-emerald-800">
                    Payout Successfully Authorized
                </p>

                <p class="mt-2 text-sm text-emerald-700">

                    Authorized by:

                    {{ $payout->authorizingOfficer?->name
                        ?? 'Approval Officer' }}

                </p>

                @if($payout->admin_authorized_at)

                    <p class="mt-1 text-sm text-emerald-700">

                        {{ $payout->admin_authorized_at
                            ->timezone('Africa/Accra')
                            ->format('d M Y, h:i A') }}

                    </p>

                @endif

                <p class="mt-3 text-sm text-emerald-700">

                    This payout is awaiting financial processing.
                    No funds have been disbursed at this stage.

                </p>

            </div>

        @else

            <p class="mt-4 text-sm text-slate-500">
                No review actions are available for the
                current payout status.
            </p>

        @endif

    </section>

@endif
