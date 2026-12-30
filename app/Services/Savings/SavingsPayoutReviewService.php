<?php

namespace App\Services\Savings;

use App\Enums\SavingsPayoutStatus as Status;
use App\Models\User;
use App\Models\CustomerProfile;
use App\Models\CustomerPayoutAccount;
use App\Models\SavingsChallenge;
use App\Models\SavingsPayoutRequest;
use App\Models\SavingsPayoutReview;
use App\Models\SavingsPayoutEvent;
use App\Services\Finance\FinancialAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SavingsPayoutReviewService
{
    public function __construct(
        private SavingsPayoutRevalidationService $revalidation,
        private FinancialAuditService $audit
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Claim request
    |--------------------------------------------------------------------------
    */

    public function claim(
        User $officer,
        SavingsPayoutRequest $payout
    ): SavingsPayoutRequest {

        return $this->execute(
            $officer,
            $payout,
            'savings-payouts.review',
            function ($officer, $payout) {

                $this->assertStatus(
                    $payout,
                    Status::Requested
                );

                return $this->transition(
                    $payout,
                    $officer,
                    Status::UnderReview,
                    'payout.review_started',
                    [
                        'assigned_to' => $officer->id,
                        'assigned_at' => now(),
                        'review_round' =>
                            $payout->review_round + 1,
                    ]
                );
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Recommend approval
    |--------------------------------------------------------------------------
    */

    public function recommend(
        User $officer,
        SavingsPayoutRequest $payout,
        array $checklist,
        string $remarks
    ): SavingsPayoutRequest {

        $this->assertChecklist($checklist);

        $remarks = $this->validateRemarks($remarks);

        return $this->execute(
            $officer,
            $payout,
            'savings-payouts.review',
            function ($officer, $payout) use (
                $checklist,
                $remarks
            ) {

                $this->assertStatus(
                    $payout,
                    Status::UnderReview
                );

                $this->assertAssignedOfficer(
                    $officer,
                    $payout
                );

                $assessment = $this->revalidation
                    ->assess($payout);

                $this->recordReview(
                    $payout,
                    $officer,
                    'recommend_approval',
                    $remarks,
                    $checklist,
                    $assessment
                );

                return $this->transition(
                    $payout,
                    $officer,
                    Status::Reviewed,
                    'payout.review_completed',
                    [
                        'reviewed_by' => $officer->id,
                        'reviewed_at' => now(),
                    ]
                );
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Independent authorization
    |--------------------------------------------------------------------------
    */

    public function authorize(
        User $officer,
        SavingsPayoutRequest $payout,
        string $remarks
    ): SavingsPayoutRequest {

        $remarks = $this->validateRemarks($remarks);

        return $this->execute(
            $officer,
            $payout,
            'savings-payouts.approve',
            function ($officer, $payout) use (
                $remarks
            ) {

                $this->assertStatus(
                    $payout,
                    Status::Reviewed
                );

                $this->assertIndependentOfficer(
                    $officer,
                    $payout
                );

                $recommendation = $payout->reviews()
                    ->where(
                        'review_round',
                        $payout->review_round
                    )
                    ->where(
                        'decision',
                        'recommend_approval'
                    )
                    ->firstOrFail();

                if (
                    (int) $recommendation->officer_id
                        !== (int) $payout->reviewed_by
                ) {

                    $this->rejectAction(
                        'The review evidence is inconsistent.'
                    );
                }

                $this->assertChecklist(
                    $recommendation->checklist ?? []
                );

                // Independently repeat automated checks.

                $assessment = $this->revalidation
                    ->assess($payout);

                if (!PayoutAuthorizationEvidence::matches($recommendation->assessment_snapshot, $assessment)) {
                    $this->rejectAction('Financial review evidence has changed or predates integrity checks. Flag an exception and reopen for fresh review.');
                }

                $this->recordReview(
                    $payout,
                    $officer,
                    'authorize',
                    $remarks,
                    null,
                    $assessment
                );

                return $this->transition(
                    $payout,
                    $officer,
                    Status::Authorized,
                    'payout.admin_authorized',
                    [
                        'authorized_by' => $officer->id,
                        'admin_authorized_at' => now(),
                    ]
                );
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reject request
    |--------------------------------------------------------------------------
    */

    public function reject(
        User $officer,
        SavingsPayoutRequest $payout,
        string $remarks
    ): SavingsPayoutRequest {

        $remarks = $this->validateRemarks(
            $remarks,
            1000
        );

        return $this->execute(
            $officer,
            $payout,
            'savings-payouts.approve',
            function ($officer, $payout) use (
                $remarks
            ) {

                if (!in_array($payout->status, [
                    Status::UnderReview,
                    Status::Reviewed,
                    Status::Exception,
                ], true)) {

                    $this->rejectAction(
                        'This payout cannot be rejected.'
                    );
                }

                $this->assertIndependentOfficer(
                    $officer,
                    $payout,
                    requireReview: false
                );

                if ($payout->financialPostings()->exists() || $payout->disbursements()->exists()) {
                    $this->rejectAction('Financial activity exists; rejection is blocked.');
                }

                $this->recordReview(
                    $payout,
                    $officer,
                    'reject',
                    $remarks
                );

                return $this->transition(
                    $payout,
                    $officer,
                    Status::Rejected,
                    'payout.rejected',
                    [
                        'rejected_by' => $officer->id,
                        'rejected_at' => now(),
                        'rejection_reason' => $remarks,
                        'active_slot' => null,
                    ]
                );
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Flag exception
    |--------------------------------------------------------------------------
    */

    public function flagException(
        User $officer,
        SavingsPayoutRequest $payout,
        string $code,
        string $remarks
    ): SavingsPayoutRequest {

        $remarks = $this->validateRemarks($remarks);

        if (!array_key_exists(
            $code,
            config('payouts.exception_codes', [])
        )) {

            $this->rejectAction(
                'Invalid exception category.'
            );
        }

        return $this->execute(
            $officer,
            $payout,
            'savings-payouts.view',
            function ($officer, $payout) use (
                $code,
                $remarks
            ) {

                if (
                    $payout->status === Status::UnderReview
                ) {

                    abort_unless(
                        $officer->can(
                            'savings-payouts.review'
                        ),
                        403
                    );

                    $this->assertAssignedOfficer(
                        $officer,
                        $payout
                    );

                } elseif (
                    $payout->status === Status::Reviewed
                ) {

                    abort_unless(
                        $officer->can(
                            'savings-payouts.approve'
                        ),
                        403
                    );

                    $this->assertIndependentOfficer(
                        $officer,
                        $payout
                    );

                } elseif ($payout->status === Status::Authorized) {
                    abort_unless($officer->can('savings-payouts.exceptions.manage'), 403);
                    if ($payout->financialPostings()->exists() || $payout->disbursements()->exists()) {
                        $this->rejectAction('Financial activity exists; use the financial exception workflow.');
                    }
                } else {

                    $this->rejectAction(
                        'This payout cannot be flagged.'
                    );
                }

                $this->recordReview(
                    $payout,
                    $officer,
                    'flag_exception',
                    $remarks,
                    null,
                    ['exception_code' => $code]
                );

                return $this->transition(
                    $payout,
                    $officer,
                    Status::Exception,
                    $payout->status === Status::Authorized
                        ? 'payout.authorization_held' : 'payout.exception_flagged',
                    [
                        'exception_code' => $code,
                    ]
                );
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Reopen after investigation
    |--------------------------------------------------------------------------
    */

    public function reopen(
        User $manager,
        SavingsPayoutRequest $payout,
        int $reviewOfficerId,
        string $remarks
    ): SavingsPayoutRequest {

        $remarks = $this->validateRemarks($remarks);

        return $this->execute(
            $manager,
            $payout,
            'savings-payouts.exceptions.manage',
            function ($manager, $payout) use (
                $reviewOfficerId,
                $remarks
            ) {

                $this->assertStatus(
                    $payout,
                    Status::Exception
                );

                if ($payout->financialPostings()->exists() || $payout->disbursements()->exists()) {
                    $this->rejectAction('Financial activity exists; reopening is blocked.');
                }

                $reviewOfficer = User::query()
                    ->findOrFail($reviewOfficerId);

                $this->assertOfficer(
                    $reviewOfficer,
                    $payout,
                    'savings-payouts.review'
                );

                if (
                    (int) $manager->id
                        === (int) $reviewOfficer->id
                ) {

                    $this->rejectAction(
                        'Assign a separate review officer.'
                    );
                }

                $this->recordReview(
                    $payout,
                    $manager,
                    'reopen',
                    $remarks,
                    null,
                    [
                        'new_review_officer_id' =>
                            $reviewOfficer->id,
                    ]
                );

                return $this->transition(
                    $payout,
                    $manager,
                    Status::UnderReview,
                    'payout.review_reopened',
                    [
                        'assigned_to' =>
                            $reviewOfficer->id,

                        'assigned_at' => now(),

                        'reviewed_by' => null,

                        'reviewed_at' => null,
                        'authorized_by' => null,
                        'admin_authorized_at' => null,

                        'exception_code' => null,

                        'review_round' =>
                            $payout->review_round + 1,
                    ]
                );
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Transaction boundary
    |--------------------------------------------------------------------------
    */

    private function execute(
        User $officer,
        SavingsPayoutRequest $payout,
        string $permission,
        callable $callback
    ): SavingsPayoutRequest {

        abort_unless(
            config('payouts.review_enabled'),
            503,
            'Payout review is currently unavailable.'
        );

        return DB::transaction(function () use (
            $officer,
            $payout,
            $permission,
            $callback
        ) {

            app(\App\Services\Finance\FinancialOperationLock::class)->acquire(\App\Services\Finance\FinancialOperationLock::PAYOUT_INTEGRITY);

            // Follow the customer-first locking convention.

            User::query()
                ->lockForUpdate()
                ->findOrFail($payout->user_id);

            CustomerProfile::query()
                ->where('user_id', $payout->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail(
                    $payout->savings_challenge_id
                );

            CustomerPayoutAccount::query()
                ->lockForUpdate()
                ->findOrFail(
                    $payout->customer_payout_account_id
                );

            \App\Models\SavingsChallengeMaturity::query()
                ->where('savings_challenge_id', $payout->savings_challenge_id)
                ->lockForUpdate()->firstOrFail();

            $payout = SavingsPayoutRequest::query()
                ->lockForUpdate()
                ->findOrFail($payout->id);

            $officer = User::query()
                ->findOrFail($officer->id);

            $this->assertOfficer(
                $officer,
                $payout,
                $permission
            );

            return $callback($officer, $payout);

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Authorization and validation
    |--------------------------------------------------------------------------
    */

    private function assertOfficer(
        User $officer,
        SavingsPayoutRequest $payout,
        string $permission
    ): void {

        abort_unless(
            $officer->is_active
            && $officer->hasVerifiedEmail()
            && !$officer->must_change_password
            && !$officer->hasRole('customer')
            && (int) $officer->id !== (int) $payout->user_id
            && $officer->can('savings-payouts.view')
            && $officer->can($permission),
            403
        );
    }

    private function assertStatus(
        SavingsPayoutRequest $payout,
        Status $status
    ): void {

        if ($payout->status !== $status) {

            $this->rejectAction(
                'The payout status has changed. Refresh and try again.'
            );
        }
    }

    private function assertAssignedOfficer(
        User $officer,
        SavingsPayoutRequest $payout
    ): void {

        abort_unless(
            (int) $payout->assigned_to
                === (int) $officer->id,
            403
        );
    }

    private function assertIndependentOfficer(
        User $officer,
        SavingsPayoutRequest $payout,
        bool $requireReview = true
    ): void {

        if (
            ($requireReview && !$payout->reviewed_by)

            || (int) $payout->assigned_to
                === (int) $officer->id

            || (int) $payout->reviewed_by
                === (int) $officer->id
        ) {

            $this->rejectAction(
                'A separate approval officer is required.'
            );
        }
    }

    private function assertChecklist(
        array $checklist
    ): void {

        $required = array_keys(
            config('payouts.review_checklist', [])
        );

        if (empty($required)) {

            $this->rejectAction(
                'The review checklist is not configured.'
            );
        }

        if (
            array_diff($required, $checklist)
            || array_diff($checklist, $required)
            || count($checklist) !== count($required)
        ) {

            $this->rejectAction(
                'Complete every required review check.'
            );
        }
    }

    private function validateRemarks(
        string $remarks,
        int $max = 3000
    ): string {

        $remarks = trim($remarks);

        validator(
            ['remarks' => $remarks],
            [
                'remarks' => [
                    'required',
                    'string',
                    'min:20',
                    'max:'.$max,
                ],
            ]
        )->validate();

        return $remarks;
    }

    /*
    |--------------------------------------------------------------------------
    | Immutable administrative evidence
    |--------------------------------------------------------------------------
    */

    private function recordReview(
        SavingsPayoutRequest $payout,
        User $officer,
        string $decision,
        string $remarks,
        ?array $checklist = null,
        ?array $assessment = null
    ): void {

        $review = new SavingsPayoutReview();

        $review->forceFill([
            'savings_payout_request_id' => $payout->id,
            'officer_id' => $officer->id,
            'review_round' => $payout->review_round,
            'decision' => $decision,
            'checklist' => $checklist,
            'assessment_snapshot' => $assessment,
            'remarks' => $remarks,
            'reviewed_at' => now(),
        ])->save();
    }

    private function transition(
        SavingsPayoutRequest $payout,
        User $officer,
        Status $next,
        string $event,
        array $attributes = []
    ): SavingsPayoutRequest {

        $previous = $payout->status;

        if (!$previous->canTransitionTo($next)) {

            $this->rejectAction(
                'Invalid payout status transition.'
            );
        }

        $payout->forceFill(array_merge(
            $attributes,
            ['status' => $next]
        ))->save();

        $record = new SavingsPayoutEvent();

        $record->forceFill([
            'savings_payout_request_id' => $payout->id,
            'actor_id' => $officer->id,
            'event' => $event,
            'previous_status' => $previous->value,
            'new_status' => $next->value,
            'metadata' => [
                'review_round' => $payout->review_round,
            ],
            'occurred_at' => now(),
        ])->save();

        $this->audit->record(
            $officer,
            $event,
            'savings_payout_request',
            $payout->id,
            [
                'reference' => $payout->reference,
                'previous_status' => $previous->value,
                'new_status' => $next->value,
                'review_round' => $payout->review_round,
                'amount' => $payout->net_amount,
                'currency' => $payout->currency,
            ]
        );

        return $payout;
    }

    private function rejectAction(
        string $message
    ): never {

        throw ValidationException::withMessages([
            'payout' => $message,
        ]);
    }
}
