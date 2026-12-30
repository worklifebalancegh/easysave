<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class FinancialOperationLock
{
    public const PAYOUT_INTEGRITY = 'payout_integrity';

    public function acquire(string $name): void
    {
        if (DB::transactionLevel() === 0) {

            throw new RuntimeException(
                'Financial operation lock requires a transaction.'
            );
        }

        $lock = DB::table('financial_operation_locks')
            ->where('name', $name)
            ->lockForUpdate()
            ->first();

        if (!$lock) {

            throw new RuntimeException(
                'Financial operation lock is not configured.'
            );
        }
    }
}
