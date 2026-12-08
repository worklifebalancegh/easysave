<?php

namespace App\Services\Finance;

use App\Models\Payment;
use App\Models\PaymentReceipt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentReceiptService
{
    public function issue(Payment $payment): PaymentReceipt
    {
        if ($payment->status !== 'approved') {
            throw ValidationException::withMessages([
                'payment' => 'Only approved payments can receive receipts.',
            ]);
        }

        if (!$payment->ledgerTransaction()->exists()
            || !$payment->reconciliation()->exists()) {
            throw ValidationException::withMessages([
                'payment' => 'Payment posting or reconciliation is missing.',
            ]);
        }

        $existing = PaymentReceipt::query()
            ->where('payment_id', $payment->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $number = 'ESG-' . now()->format('Y') . '-' .
            strtoupper((string) Str::ulid());

        $receipt = new PaymentReceipt();

        $receipt->forceFill([
            'payment_id' => $payment->id,
            'receipt_number' => $number,
            'verification_hash' => $this->token($number),
            'status' => 'issued',
            'issued_at' => now(),
        ])->save();

        return $receipt;
    }

    public function token(string $receiptNumber): string
    {
        $key = config('services.receipts.signing_key');

        if (!is_string($key) || strlen($key) < 32) {
            throw new \RuntimeException(
                'Receipt signing key is not configured.'
            );
        }

        return hash_hmac('sha256', $receiptNumber, $key);
    }

    public function verify(
        PaymentReceipt $receipt,
        string $token
    ): bool {
        return hash_equals(
            $receipt->verification_hash,
            $token
        );
    }


    public function verificationUrl(PaymentReceipt $receipt): string
    {
        return route('receipts.verify', [
            'number' => $receipt->receipt_number,
            'token' => $receipt->verification_hash,
        ]);
    }


}
