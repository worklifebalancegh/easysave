<?php

namespace App\Services\Finance;

use App\Models\CustomerLedgerEntry;
use App\Support\Money;
use Carbon\CarbonInterface;

class CustomerLiabilityService
{
    public function balance(
        int $userId,
        ?int $challengeId = null,
        ?CarbonInterface $asOf = null
    ): string {
        $entries = CustomerLedgerEntry::query()
            ->where('user_id', $userId)
            ->when(
                $challengeId !== null,
                fn ($query) =>
                    $query->where(
                        'savings_challenge_id',
                        $challengeId
                    )
            )
            ->when(
                $asOf !== null,
                fn ($query) =>
                    $query->where('posted_at', '<=', $asOf)
            )
            ->orderBy('id')
            ->cursor();

        $balance = 0;

        foreach ($entries as $entry) {
            $amount = Money::toPesewas(
                (string) $entry->amount
            );

            $balance += $entry->side === 'credit'
                ? $amount
                : -$amount;
        }

        if ($balance < 0) {
            throw new \RuntimeException(
                'Negative customer savings liability detected.'
            );
        }

        return Money::toDecimal($balance);
    }
}
