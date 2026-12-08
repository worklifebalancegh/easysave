<?php

namespace App\Enums;

enum ExternalTransactionDirection: string
{
    case Credit = 'credit';
    case Debit = 'debit';

    public function ledgerSide(): string
    {
        return match ($this) {
            self::Credit => 'debit',
            self::Debit => 'credit',
        };
    }
}
