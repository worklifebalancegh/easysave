<?php

namespace App\Services;

use App\Enums\SavingsChallengeStatus as Status;
use App\Models\ContributionAllocation;
use App\Models\Payment;
use App\Models\PaymentReconciliation;
use App\Models\PaymentReview;
use App\Models\SavingsChallenge;
use App\Models\SavingsSchedule;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Finance\ContributionPostingIntegrityService;
use App\Services\Finance\GeneralLedgerPostingService;
use App\Services\Finance\LedgerJournalSealService;
use App\Services\Finance\PaymentReceiptService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualPaymentVerificationService
{
    public function __construct(
        private readonly GeneralLedgerPostingService $ledgerPosting,
        private readonly ContributionPostingIntegrityService $postingIntegrity,
        private readonly PaymentReceiptService $receiptService,
        private readonly SavingsCompletionService $completionService,
        private readonly LedgerJournalSealService $sealing,
    ) {}

    /**
     * Approve an independently verified and reconciled
     * manual Mobile Money contribution.
     *
     * All database changes must succeed or fail together.
     */
    public function approve(
        Payment $payment,
        User $admin
    ): void {
        abort_unless(
            $admin->can('payments.approve'),
            403,
            'You are not authorized to approve payments.'
        );

        DB::transaction(function () use ($payment, $admin) {

            app(\App\Services\Finance\FinancialOperationLock::class)->acquire(\App\Services\Finance\FinancialOperationLock::PAYOUT_INTEGRITY);

            /*
             * 1. Lock the payment.
             */
            $payment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            abort_unless(
                $payment->status === 'pending',
                409,
                'Payment has already been reviewed.'
            );

            abort_if(
                $payment->recorded_by_staff_id !== null
                    && (int) $payment->recorded_by_staff_id === (int) $admin->id,
                403,
                'The officer who recorded this payment cannot approve it.'
            );

            abort_unless(
                $payment->method === 'manual_momo',
                422,
                'This service only processes manual MoMo payments.'
            );

            abort_unless(
                $payment->currency === 'GHS',
                422,
                'Unsupported payment currency.'
            );

            $amount = Money::toPesewas(
                (string) $payment->amount
            );

            abort_unless(
                $amount > 0,
                422,
                'Payment amount must be greater than zero.'
            );

            /*
             * 2. Lock and validate the savings challenge.
             */
            $challenge = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($payment->savings_challenge_id);

            abort_unless(
                $challenge->user_id === $payment->user_id,
                422,
                'Payment does not belong to the challenge owner.'
            );

            abort_unless(
                in_array($challenge->status, [
                    Status::PendingPayment,
                    Status::Active,
                ], true),
                422,
                'Challenge is not eligible for payment posting.'
            );

            if ($challenge->status === Status::PendingPayment) {
                abort_unless(
                    $challenge->enrollment_approved_at !== null
                    && $challenge->enrollment_approved_by !== null,
                    422,
                    'Enrollment has not been approved.'
                );
            }

            /*
             * 3. Lock the reconciliation record.
             */
            $reconciliation = PaymentReconciliation::query()
                ->where('payment_id', $payment->id)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $reconciliation !== null,
                422,
                'Payment must be reconciled before approval.'
            );

            /*
             * 4. Lock the verified wallet credit.
             */
            $wallet = WalletTransaction::query()
                ->lockForUpdate()
                ->findOrFail(
                    $reconciliation->wallet_transaction_id
                );

            abort_unless(
                $wallet->status === 'verified',
                409,
                'Wallet credit is not available for posting.'
            );

            abort_unless(
                $wallet->transaction_type === 'credit',
                422,
                'Only incoming wallet credits may fund savings.'
            );

            abort_unless(
                $wallet->payment_destination_id
                    === $payment->payment_destination_id
                && $wallet->currency === $payment->currency,
                422,
                'Wallet destination or currency does not match.'
            );

            abort_unless(
                Money::toPesewas((string) $wallet->amount)
                    === $amount,
                422,
                'Wallet credit amount does not match payment.'
            );

            /*
             * 5. Verify the source reference.
             */
            abort_unless(
                filled($wallet->provider_transaction_id)
                && filled($wallet->verified_at)
                && filled($wallet->verified_by),
                422,
                'Wallet credit lacks complete verification evidence.'
            );

            if (filled($payment->transaction_reference)) {
                abort_unless(
                    trim((string) $payment->transaction_reference)
                        === trim((string) $wallet->transaction_reference),
                    422,
                    'Payment and wallet references do not match.'
                );
            }

            /*
             * 6. Enforce four-officer separation of duties.
             */
            $officers = [
                (int) $wallet->recorded_by,
                (int) $wallet->verified_by,
                (int) $reconciliation->matched_by,
                (int) $admin->id,
            ];

            abort_unless(
                min($officers) > 0
                && count(array_unique($officers)) === 4,
                403,
                'Financial verification requires independent officers.'
            );

            abort_unless(
                PaymentReconciliation::query()
                    ->where('payment_id', $payment->id)
                    ->where('wallet_transaction_id', $wallet->id)
                    ->exists(),
                409,
                'Payment reconciliation is no longer valid.'
            );

            /*
             * 7. Lock installment schedules.
             */
            $schedules = SavingsSchedule::query()
                ->where('savings_challenge_id', $challenge->id)
                ->orderBy('period_number')
                ->lockForUpdate()
                ->get();

            abort_unless(
                $schedules->isNotEmpty(),
                422,
                'Savings challenge has no contribution schedule.'
            );

            $outstanding = 0;

            foreach ($schedules as $schedule) {
                $expected = Money::toPesewas(
                    (string) $schedule->expected_amount
                );

                $paid = Money::toPesewas(
                    (string) $schedule->paid_amount
                );

                if ($expected <= 0 || $paid > $expected) {
                    throw ValidationException::withMessages([
                        'schedule' =>
                            'Invalid savings schedule balance detected.',
                    ]);
                }

                $outstanding += $expected - $paid;
            }

            abort_unless(
                $amount <= $outstanding,
                422,
                'Payment exceeds the remaining savings target.'
            );

            /*
             * 8. Post general ledger and customer subledger.
             */
            $journal = $this->ledgerPosting
                ->postContribution(
                    $payment,
                    $admin->id
                );

            /*
             * 9. Validate posting integrity and journal seal.
             */
            $this->postingIntegrity->assertValid($journal);
            $this->sealing->assertSealValid($journal);

            $postedAt = $journal->posted_at;

            /*
             * 10. Allocate payment to schedules.
             */
            $remaining = $amount;
            $allocatedTotal = 0;

            foreach ($schedules as $schedule) {
                if ($remaining === 0) {
                    break;
                }

                $expected = Money::toPesewas(
                    (string) $schedule->expected_amount
                );

                $previouslyPaid = Money::toPesewas(
                    (string) $schedule->paid_amount
                );

                $due = $expected - $previouslyPaid;

                if ($due <= 0) {
                    continue;
                }

                $allocated = min($remaining, $due);
                $newPaid = $previouslyPaid + $allocated;

                $allocation = new ContributionAllocation();

                $allocation->forceFill([
                    'payment_id' => $payment->id,
                    'savings_schedule_id' => $schedule->id,
                    'amount' => Money::toDecimal($allocated),
                ])->save();

                $schedule->forceFill([
                    'paid_amount' => Money::toDecimal($newPaid),
                    'status' => $newPaid === $expected
                        ? 'paid'
                        : 'partial',
                    'paid_at' => $newPaid === $expected
                        ? $postedAt
                        : null,
                ])->save();

                $remaining -= $allocated;
                $allocatedTotal += $allocated;
            }

            abort_unless(
                $remaining === 0
                && $allocatedTotal === $amount,
                422,
                'Contribution allocation is incomplete.'
            );

            /*
             * 11. Update challenge contribution total.
             */
            $previousTotal = Money::toPesewas(
                (string) $challenge->total_contributed
            );

            $challenge->total_contributed = Money::toDecimal(
                $previousTotal + $amount
            );

            /*
             * 12. Activate after first verified contribution.
             */
            if ($challenge->status === Status::PendingPayment) {
                $challenge->status = Status::Active;
                $challenge->activated_at = $postedAt;
                $challenge->first_contribution_at = $postedAt;
            }

            $challenge->save();

            /*
             * 13. Consume the verified wallet credit.
             */
            $wallet->forceFill([
                'status' => 'consumed',
            ])->save();

            /*
             * 14. Mark customer payment approved.
             */
            $payment->forceFill([
                'status' => 'approved',
                'verified_at' => $postedAt,
                'verified_by' => $admin->id,
                'verification_reference' =>
                    $wallet->provider_transaction_id,
                'verification_source' =>
                    'verified_wallet_transaction',
                'rejection_reason' => null,
            ])->save();

            /*
             * 15. Apply challenge completion policy after
             *     finalizing wallet consumption and payment approval.
             */
            $this->completionService
                ->completeIfFullyFunded($challenge);

            /*
             * 16. Record approval audit history.
             */
            $review = new PaymentReview();

            $review->forceFill([
                'payment_id' => $payment->id,
                'reviewed_by' => $admin->id,
                'previous_status' => 'pending',
                'new_status' => 'approved',
                'reason' =>
                    'Approved against independently verified '
                    . 'and reconciled wallet credit.',
            ])->save();

            /*
             * 17. Issue the official receipt.
             */
            $this->receiptService->issue($payment);

            /*
             * 18. Database transaction commits only if
             *     all operations above succeed.
             */

        }, 3);
    }

    /**
     * Reject an unapproved payment claim.
     *
     * A claim already linked to a wallet credit cannot
     * be rejected until its reconciliation is released
     * through an audited independent process.
     */
    public function reject(
        Payment $payment,
        User $admin,
        string $reason
    ): void {
        abort_unless(
            $admin->can('payments.reject'),
            403,
            'You are not authorized to reject payments.'
        );

        $reason = trim($reason);

        if (mb_strlen($reason) < 10
            || mb_strlen($reason) > 2000) {
            throw ValidationException::withMessages([
                'reason' =>
                    'Provide a rejection reason between 10 and 2000 characters.',
            ]);
        }

        DB::transaction(function () use (
            $payment,
            $admin,
            $reason
        ) {
            app(\App\Services\Finance\FinancialOperationLock::class)->acquire(\App\Services\Finance\FinancialOperationLock::PAYOUT_INTEGRITY);
            $payment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            abort_unless(
                $payment->status === 'pending',
                409,
                'Only pending payments may be rejected.'
            );

            $hasReconciliation = PaymentReconciliation::query()
                ->where('payment_id', $payment->id)
                ->exists();

            abort_if(
                $hasReconciliation,
                409,
                'This payment is already reconciled. '
                . 'Release the reconciliation through '
                . 'the controlled finance workflow first.'
            );

            abort_if(
                $payment->ledgerTransaction()->exists(),
                409,
                'Payment already has a financial posting.'
            );

            $payment->forceFill([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'verified_by' => $admin->id,
                'verified_at' => now(),
            ])->save();

            $review = new PaymentReview();

            $review->forceFill([
                'payment_id' => $payment->id,
                'reviewed_by' => $admin->id,
                'previous_status' => 'pending',
                'new_status' => 'rejected',
                'reason' => $reason,
            ])->save();

        }, 3);
    }
}
