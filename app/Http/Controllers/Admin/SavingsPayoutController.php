<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SavingsPayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\SavingsPayoutRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\User;
use App\Services\Savings\SavingsPayoutReviewService;
use App\Services\Savings\SavingsPayoutReservationService;

class SavingsPayoutController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => [
                'nullable',
                'string',
                'max:100',
            ],

            'status' => [
                'nullable',
                Rule::in(array_column(
                    SavingsPayoutStatus::cases(),
                    'value'
                )),
            ],
        ]);

        $status = $validated['status'] ?? null;

        $search = trim($validated['search'] ?? '');

        $payouts = SavingsPayoutRequest::query()
            ->with([
                'user:id,name',
                'challenge',
            ])
            ->when(
                $status,
                fn ($query) =>
                    $query->where('status', $status)
            )
            ->when($search !== '', function ($query) use (
                $search
            ) {

                $query->where(function ($query) use (
                    $search
                ) {

                    $query->where(
                        'reference',
                        'like',
                        "%{$search}%"
                    )->orWhereHas(
                        'user',
                        fn ($user) => $user->where(
                            'name',
                            'like',
                            "%{$search}%"
                        )
                    );
                });
            })
            ->latest('requested_at')
            ->paginate(20)
            ->withQueryString();

        $pending = SavingsPayoutRequest::query()
            ->where('currency', 'GHS')
            ->where('status', 'requested');

        // $summary = [
        //     'pending_count' => (clone $pending)->count(),
        //
        //     'pending_amount' => (string)
        //         (clone $pending)->sum('net_amount'),
        //
        //     'under_review_count' =>
        //         SavingsPayoutRequest::query()
        //             ->where('status', 'under_review')
        //             ->count(),
        //
        //     'cancelled_count' =>
        //         SavingsPayoutRequest::query()
        //             ->where('status', 'cancelled')
        //             ->count(),
        // ];



        $summary = [];

        foreach ([
            'requested',
            'under_review',
            'reviewed',
            'authorized',
            'approved',
            'processing',
            'settled',
            'failed',
            'exception',
            'rejected',
        ] as $status) {

            $query = SavingsPayoutRequest::query()
                ->where('currency', 'GHS')
                ->where('status', $status);

            $summary[$status] = [
                'count' => (clone $query)->count(),

                'amount' => bcadd(
                    (string) (clone $query)->sum('net_amount'),
                    '0.00',
                    2
                ),
            ];
        }





        return response()
            ->view(
                'admin.savings-payouts.index',
                compact('payouts', 'summary')
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }





    public function show(
        Request $request,
        SavingsPayoutRequest $payout
    ) {

        $payout->load([
            'user.customerProfile',
            'challenge.maturity',
            'payoutAccount',
            'assignedOfficer',
            'reviewingOfficer',
            'authorizingOfficer',
            'reviews.officer',
            'events.actor',
            'reservationPosting.ledgerTransaction.seal',
            'settlementPosting.ledgerTransaction.seal',
            'reservationReversalPosting.ledgerTransaction.seal',
            'activeDisbursement.verifyingOfficer',
            'activeDisbursement.sourceAccount',
            'activeDisbursement.preparingOfficer',
            'activeDisbursement.recordingOfficer',
        ]);

        $reviewOfficers = collect();

        if ($request->user()->can(
            'savings-payouts.exceptions.manage'
        )) {

            $reviewOfficers = User::permission(
                'savings-payouts.review'
            )
                ->where('is_active', true)
                ->whereNotNull('email_verified_at')
                ->where('must_change_password', false)
                ->whereDoesntHave(
                    'roles',
                    fn ($query) =>
                        $query->where('name', 'customer')
                )
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        $sourceAccounts = collect();
        if ($payout->status === SavingsPayoutStatus::Approved && $request->user()->can('savings-payouts.process')) {
            $sourceAccounts = \App\Models\ExternalFinancialAccount::query()
                ->where('status', 'active')->where('currency', 'GHS')
                ->whereNotNull('verified_by')->whereNotNull('verified_at')
                ->where('account_type', $payout->payoutAccount?->account_type)
                ->whereHas('ledgerAccount', fn ($q) => $q->where('type', 'asset')->where('currency', 'GHS'))
                ->orderBy('account_name')->get();
        }

        return response()
            ->view(
                'admin.savings-payouts.show',
                compact('payout', 'reviewOfficers', 'sourceAccounts')
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function claim(
        Request $request,
        SavingsPayoutRequest $payout,
        SavingsPayoutReviewService $service
    ) {

        $service->claim(
            $request->user(),
            $payout
        );

        return $this->redirectToPayout(
            $payout,
            'Payout assigned to you for review.'
        );
    }

    public function recommend(
        Request $request,
        SavingsPayoutRequest $payout,
        SavingsPayoutReviewService $service
    ) {

        $validated = $request->validate([
            'checklist' => [
                'required',
                'array',
                'max:30',
            ],

            'checklist.*' => [
                'required',
                'string',
                'distinct',
                Rule::in(array_keys(
                    config('payouts.review_checklist', [])
                )),
            ],

            'remarks' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $service->recommend(
            $request->user(),
            $payout,
            $validated['checklist'],
            $validated['remarks']
        );

        return $this->redirectToPayout(
            $payout,
            'Payout review completed. Awaiting independent approval.'
        );
    }

    public function authorize(
        Request $request,
        SavingsPayoutRequest $payout,
        SavingsPayoutReviewService $service
    ) {

        $validated = $request->validate([
            'remarks' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],

            'confirm_authorization' => [
                'required',
                'accepted',
            ],
        ]);

        $service->authorize(
            $request->user(),
            $payout,
            $validated['remarks']
        );

        return $this->redirectToPayout(
            $payout,
            'Payout authorized. Awaiting financial reservation.'
        );
    }

    public function reject(
        Request $request,
        SavingsPayoutRequest $payout,
        SavingsPayoutReviewService $service
    ) {

        $validated = $request->validate([
            'remarks' => [
                'required',
                'string',
                'min:20',
                'max:1000',
            ],
        ]);

        $service->reject(
            $request->user(),
            $payout,
            $validated['remarks']
        );

        return $this->redirectToPayout(
            $payout,
            'Payout request rejected.'
        );
    }

    public function flagException(
        Request $request,
        SavingsPayoutRequest $payout,
        SavingsPayoutReviewService $service
    ) {

        $validated = $request->validate([
            'exception_code' => [
                'required',
                Rule::in(array_keys(
                    config('payouts.exception_codes', [])
                )),
            ],

            'remarks' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $service->flagException(
            $request->user(),
            $payout,
            $validated['exception_code'],
            $validated['remarks']
        );

        return $this->redirectToPayout(
            $payout,
            'Payout flagged for investigation.'
        );
    }

    public function reopen(
        Request $request,
        SavingsPayoutRequest $payout,
        SavingsPayoutReviewService $service
    ) {

        $validated = $request->validate([
            'review_officer_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],

            'remarks' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $service->reopen(
            $request->user(),
            $payout,
            (int) $validated['review_officer_id'],
            $validated['remarks']
        );

        return $this->redirectToPayout(
            $payout,
            'Payout reopened for a new review.'
        );
    }

    public function reserve(
        Request $request,
        SavingsPayoutRequest $payout,
        SavingsPayoutReservationService $service
    ) {
        $request->validate(['confirm_reservation' => ['required', 'accepted']]);
        $service->reserve($request->user(), $payout);

        return $this->redirectToPayout($payout, 'Funds reserved. No money has been transferred.');
    }

    private function redirectToPayout(
        SavingsPayoutRequest $payout,
        string $message
    ) {

        return redirect()
            ->route(
                'admin.savings-payouts.show',
                $payout
            )
            ->with('success', $message);
    }









}
