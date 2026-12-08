<?php

namespace App\Enums;

enum ExternalFinancialAccountStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';

    public function acceptsNewCollections(): bool
    {
        return $this === self::Active;
    }

    public function allowsHistoricalReconciliation(): bool
    {
        return $this !== self::Pending;
    }
}
