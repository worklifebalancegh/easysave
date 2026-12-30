<?php

namespace App\Services\Savings;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class PayoutExceptionPolicy
{
    // Only failures with an unambiguously local payment reference are scoped.
    // Allocation, attribution, journal, shared-account and unknown failures
    // remain global until their full impact can be established.
    private const LOCAL_PAYMENT_CODES = [
        'PAYMENT_NO_LEDGER',
        'PAYMENT_NO_RECONCILIATION',
        'RECEIPT_MISSING',
        'PAYMENT_VERIFICATION_DATE_INVALID',
    ];

    public function assertClear(int $customerId): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Exception assessment requires a transaction.');
        }

        // The caller holds PAYOUT_INTEGRITY from before the first source read.
        DB::table('financial_reconciliation_exceptions')
            ->where(function ($query) {
                $query->whereNull('status')->orWhere('status', '!=', 'resolved');
            })
            ->select(['id', 'reference_type', 'reference_id', 'exception_code'])
            ->chunkById(100, function ($exceptions) use ($customerId) {
                foreach ($exceptions as $exception) {
                    $owner = $this->localOwner($exception);
                    if ($owner === null || $owner === $customerId) {
                        throw ValidationException::withMessages([
                            'payout' => 'An unresolved relevant or system-wide financial exception blocks payout authorization. Exception ID: '.$exception->id.'.',
                        ]);
                    }
                }
            });
    }

    private function localOwner(object $exception): ?int
    {
        if ($exception->reference_type !== 'payments'
            || !in_array($exception->exception_code, self::LOCAL_PAYMENT_CODES, true)
            || !$exception->reference_id) {
            return null;
        }

        // Resolve through the payment AND challenge, not mutable free-text evidence.
        // Missing or conflicting ownership is treated as global.
        $payment = DB::table('payments as p')
            ->join('savings_challenges as c', 'c.id', '=', 'p.savings_challenge_id')
            ->where('p.id', $exception->reference_id)
            ->whereColumn('p.user_id', 'c.user_id')
            ->first(['p.user_id']);

        return $payment && (int) $payment->user_id > 0 ? (int) $payment->user_id : null;
    }
}
