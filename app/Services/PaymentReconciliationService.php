<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\PaymentReconciliation;
use App\Models\WalletTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PaymentReconciliationService
{
    public function match(
        Payment $payment,
        WalletTransaction $walletTransaction,
        User $officer
    ): PaymentReconciliation {
        abort_unless(
            $officer->can('payments.reconcile'),
            403
        );

        return DB::transaction(function () use (
            $payment,
            $walletTransaction,
            $officer
        ) {
            app(\App\Services\Finance\FinancialOperationLock::class)->acquire(\App\Services\Finance\FinancialOperationLock::PAYOUT_INTEGRITY);
            $payment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            $wallet = WalletTransaction::query()
                ->lockForUpdate()
                ->findOrFail($walletTransaction->id);

            abort_unless($payment->status === 'pending', 409);
            abort_unless($wallet->status === 'verified', 409);

            abort_unless(
                $payment->payment_destination_id ===
                    $wallet->payment_destination_id,
                422,
                'Receiving account mismatch.'
            );

            // abort_unless(
            //     $payment->currency === $wallet->currency
            //     && $payment->amount === $wallet->amount,
            //     422,
            //     'Payment amount or currency mismatch.'
            // );

            abort_unless(
                $payment->currency === $wallet->currency
                && $this->pesewas($payment->amount)
                    === $this->pesewas($wallet->amount),
                422,
                'Payment amount or currency mismatch.'
            );

            abort_unless(
                strtoupper(trim($payment->transaction_reference)) ===
                strtoupper(trim(
                    $wallet->transaction_reference
                        ?: $wallet->provider_transaction_id
                )),
                422,
                'Transaction reference mismatch.'
            );


            $normalizePhone = function (?string $number): ?string {
                if (!$number) {
                    return null;
                }

                $number = preg_replace('/[\s\-]/', '', $number);

                if (str_starts_with($number, '+233')) {
                    return '0' . substr($number, 4);
                }

                if (str_starts_with($number, '233')) {
                    return '0' . substr($number, 3);
                }

                return $number;
            };

            $claimedSender = $normalizePhone($payment->sender_phone);
            $walletSender = $normalizePhone($wallet->sender_phone);

            abort_unless(
                $claimedSender !== null
                && $walletSender !== null
                && hash_equals($claimedSender, $walletSender),
                422,
                'Sender information is missing or does not match.'
            );


            abort_if(
                $wallet->recorded_by === $officer->id
                || $wallet->verified_by === $officer->id,
                403,
                'A separate officer must reconcile this credit.'
            );

            abort_if(
                PaymentReconciliation::where(
                    'payment_id',
                    $payment->id
                )->exists(),
                409,
                'Payment has already been matched.'
            );

            abort_if(
                PaymentReconciliation::where(
                    'wallet_transaction_id',
                    $wallet->id
                )->exists(),
                409,
                'Wallet credit has already been matched.'
            );

            $reconciliation = new PaymentReconciliation();

            $reconciliation->forceFill([
                'payment_id' => $payment->id,
                'wallet_transaction_id' => $wallet->id,
                'matched_by' => $officer->id,
                'matched_at' => now(),
            ])->save();

            return $reconciliation;
        }, 3);
    }

    private function pesewas(string $value): int
    {
        if (!preg_match('/^\d{1,13}\.\d{2}$/', $value)) {
            throw new \InvalidArgumentException('Invalid monetary amount.');
        }

        [$whole, $fraction] = explode('.', $value);

        return ((int) $whole * 100) + (int) $fraction;
    }
}
