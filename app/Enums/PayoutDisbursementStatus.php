<?php

namespace App\Enums;

enum PayoutDisbursementStatus: string
{
    case Prepared = 'prepared';

    case InProgress = 'in_progress';

    case TransferRecorded = 'transfer_recorded';

    case Uncertain = 'uncertain';

    case Failed = 'failed';

    case Cancelled = 'cancelled';

    case Settled = 'settled';

    public function label(): string
    {
        return match ($this) {

            self::Prepared =>
                'Prepared',

            self::InProgress =>
                'Transfer In Progress',

            self::TransferRecorded =>
                'Awaiting Settlement Verification',

            self::Uncertain =>
                'Transfer Outcome Uncertain',

            self::Failed =>
                'Transfer Failed',

            self::Cancelled =>
                'Instruction Cancelled',

            self::Settled =>
                'Settled',

        };
    }

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {

            self::Prepared => in_array($status, [
                self::InProgress,
                self::Cancelled,
            ], true),

            self::InProgress => in_array($status, [
                self::TransferRecorded,
                self::Uncertain,
                self::Failed,
            ], true),

            self::TransferRecorded => in_array($status, [
                self::Settled,
                self::Uncertain,
            ], true),

            self::Uncertain => in_array($status, [
                self::TransferRecorded,
                self::Failed,
            ], true),

            default => false,

        };
    }

    public function releasesActiveSlot(): bool
    {
        return in_array($this, [
            self::Failed,
            self::Cancelled,
        ], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Failed,
            self::Cancelled,
            self::Settled,
        ], true);
    }
}
