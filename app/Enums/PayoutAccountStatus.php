<?php

namespace App\Enums;

enum PayoutAccountStatus: string
{
    case Pending = 'pending';

    case Verified = 'verified';

    case Rejected = 'rejected';

    case Deactivated = 'deactivated';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending Verification',
            self::Verified => 'Verified',
            self::Rejected => 'Rejected',
            self::Deactivated => 'Deactivated',
        };
    }

    public function canBeSelected(): bool
    {
        return $this === self::Verified;
    }

    public function canBeReviewed(): bool
    {
        return $this === self::Pending;
    }

    public function canBeDeactivated(): bool
    {
        return $this !== self::Deactivated;
    }
}
