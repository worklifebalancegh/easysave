<?php

namespace App\Enums;

enum SavingsChallengeStatus: string
{
    case Pending = 'pending';
    case PendingPayment = 'pending_payment';
    case Active = 'active';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Suspended = 'suspended';

    public function canSubmitPayment(): bool
    {
        return in_array($this, [
            self::PendingPayment,
            self::Active,
        ], true);
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [
                self::PendingPayment,
                self::Rejected,
                self::Cancelled,
            ], true),

            self::PendingPayment => in_array($next, [
                self::Active,
                self::Cancelled,
                self::Suspended,
            ], true),

            self::Active => in_array($next, [
                self::Completed,
                self::Suspended,
            ], true),

            self::Suspended => in_array($next, [
                self::PendingPayment,
                self::Active,
                self::Cancelled,
            ], true),

            self::Completed,
            self::Rejected,
            self::Cancelled => false,
        };
    }
}
