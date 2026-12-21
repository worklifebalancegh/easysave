<?php

namespace App\Services;

use App\Models\ContributionAllocation;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use App\Models\PaymentReview;
use App\Models\SavingsChallenge;
use App\Models\SavingsSchedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Enums\SavingsChallengeStatus as Status;
use App\Models\CustomerLedgerEntry;
use App\Services\Finance\GeneralLedgerPostingService;

class ManualPaymentVerificationService
{

    public function __construct(
        private readonly GeneralLedgerPostingService $ledgerPosting
    ) {}


    public function approve(
        Payment $payment,
        User $admin,
    ): void {
        abort_unless($admin->can('payments.approve'), 403);

        DB::transaction(function () use (
            $payment,
            $admin,
        ) {
            $payment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            abort_unless(
                $payment->status === 'pending',
                409,
                'Payment has already been reviewed.'
            );


          //Wallet Reconciliation
          $reconciliation = \App\Models\PaymentReconciliation::query()
              ->where('payment_id', $payment->id)
              ->lockForUpdate()
              ->first();

          abort_unless(
              $reconciliation !== null,
              422,
              'Payment must be reconciled before approval.'
          );

          $wallet = \App\Models\WalletTransaction::query()
              ->lockForUpdate()
              ->findOrFail($reconciliation->wallet_transaction_id);

          abort_unless(
              $wallet->status === 'verified',
              409,
              'Wallet credit is not available for posting.'
          );

          abort_unless(
              $wallet->payment_destination_id === $payment->payment_destination_id
              && $wallet->currency === $payment->currency
              && $wallet->amount === $payment->amount,
              422,
              'Reconciliation details no longer match.'
          );

          abort_if(
              $wallet->recorded_by === $admin->id
              || $wallet->verified_by === $admin->id
              || $reconciliation->matched_by === $admin->id,
              403,
              'A separate authorized officer must approve this payment.'
          );

          abort_unless(
              \App\Models\PaymentReconciliation::query()
                  ->where('wallet_transaction_id', $wallet->id)
                  ->where('payment_id', $payment->id)
                  ->exists(),
              409
          );


            $challenge = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($payment->savings_challenge_id);

            abort_unless(
                in_array($challenge->status, [
                    Status::PendingPayment,
                    Status::Active,
                ], true)
                && $challenge->user_id === $payment->user_id,
                422,
                'Challenge is not eligible for payment posting.'
            );



            $amount = $this->pesewas($payment->amount);

            abort_unless($amount > 0, 422);

            $schedules = SavingsSchedule::query()
                ->where('savings_challenge_id', $challenge->id)
                ->orderBy('period_number')
                ->lockForUpdate()
                ->get();

            $outstanding = 0;

            foreach ($schedules as $schedule) {
                $outstanding += max(
                    0,
                    $this->pesewas($schedule->expected_amount)
                    - $this->pesewas($schedule->paid_amount)
                );
            }

            abort_unless(
                $amount <= $outstanding,
                422,
                'Payment exceeds the remaining savings target.'
            );

            $cash = LedgerAccount::where('code', '1001')
                ->firstOrFail();

            $liability = LedgerAccount::where('code', '2001')
                ->firstOrFail();

            $ledger = new LedgerTransaction();

            $ledger->forceFill([
                'event_key' => 'manual-payment:' . $payment->id,
                'payment_id' => $payment->id,
                'description' => 'Verified savings contribution',
                'posted_at' => now(),
            ])->save();

            foreach ([
                [$cash->id, 'debit'],
                [$liability->id, 'credit'],
            ] as [$accountId, $side]) {
                $entry = new LedgerEntry();

                $entry->forceFill([
                    'ledger_transaction_id' => $ledger->id,
                    'ledger_account_id' => $accountId,
                    'side' => $side,
                    'amount' => $payment->amount,
                ])->save();

                if ($side === 'credit') {
                  $subledger = new CustomerLedgerEntry();

                  $subledger->forceFill([
                      'ledger_transaction_id' => $ledger->id,
                      'ledger_entry_id' => $entry->id,
                      'user_id' => $payment->user_id,
                      'savings_challenge_id' => $challenge->id,
                      'direction' => 'credit',
                      'amount' => $payment->amount,
                      'posted_at' => $ledger->posted_at,
                  ])->save();
              }

            }

            $remaining = $amount;

            foreach ($schedules as $schedule) {
                if ($remaining === 0) {
                    break;
                }

                $due = $this->pesewas($schedule->expected_amount)
                    - $this->pesewas($schedule->paid_amount);

                if ($due <= 0) {
                    continue;
                }

                $allocated = min($remaining, $due);
                $newPaid = $this->pesewas($schedule->paid_amount)
                    + $allocated;

                $allocation = new ContributionAllocation();

                $allocation->forceFill([
                    'payment_id' => $payment->id,
                    'savings_schedule_id' => $schedule->id,
                    'amount' => $this->ghs($allocated),
                ])->save();

                $schedule->forceFill([
                    'paid_amount' => $this->ghs($newPaid),
                    'status' => $newPaid ===
                        $this->pesewas($schedule->expected_amount)
                            ? 'paid'
                            : 'partial',
                    'paid_at' => $newPaid ===
                        $this->pesewas($schedule->expected_amount)
                            ? now()
                            : null,
                ])->save();

                $remaining -= $allocated;
            }

            abort_unless($remaining === 0, 422);


            if ($challenge->status === Status::PendingPayment) {
                abort_unless(
                    $challenge->enrollment_approved_at !== null
                    && $challenge->enrollment_approved_by !== null,
                    422,
                    'Enrollment has not been approved.'
                );

                $challenge->forceFill([
                    'status' => Status::Active,
                    'activated_at' => now(),
                    'first_contribution_at' => now(),
                ])->save();
            }


            $wallet->forceFill([
                'status' => 'consumed',
            ])->save();

            $challenge->forceFill([
                'total_contributed' => $this->ghs(
                    $this->pesewas($challenge->total_contributed)
                    + $amount
                ),
            ])->save();




            $payment->forceFill([
                'status' => 'approved',
                'verified_at' => now(),
                'verified_by' => $admin->id,
                'verification_reference' => $wallet->provider_transaction_id,
                'verification_source' => 'verified_wallet_transaction',
                'rejection_reason' => null,
            ])->save();


           $challenge->refresh();

           app(\App\Services\SavingsCompletionService::class)
              ->completeIfFullyFunded($challenge);


            $review = new PaymentReview();

            $review->forceFill([
                'payment_id' => $payment->id,
                'reviewed_by' => $admin->id,
                'previous_status' => 'pending',
                'new_status' => 'approved',
            ])->save();

            app(\App\Services\Finance\PaymentReceiptService::class)
              ->issue($payment);

        }, 3);
    }

    public function reject(
        Payment $payment,
        User $admin,
        string $reason
    ): void {
        abort_unless($admin->can('payments.reject'), 403);

        DB::transaction(function () use ($payment, $admin, $reason) {
            $payment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            abort_unless($payment->status === 'pending', 409);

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

    private function pesewas(string $value): int
    {
        [$whole, $fraction] = array_pad(
            explode('.', $value, 2),
            2,
            '0'
        );

        return ((int) $whole * 100)
            + (int) str_pad($fraction, 2, '0');
    }

    private function ghs(int $amount): string
    {
        return intdiv($amount, 100) . '.' .
            str_pad(
                (string) ($amount % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }
}
