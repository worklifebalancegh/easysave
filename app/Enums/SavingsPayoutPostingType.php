<?php

namespace App\Enums;

enum SavingsPayoutPostingType: string
{
    case Reservation = 'reservation';

    case Settlement = 'settlement';

    case ReservationReversal = 'reservation_reversal';

    public function label(): string
    {
        return match ($this) {

            self::Reservation =>
                'Payout Financial Reservation',

            self::Settlement =>
                'Payout Financial Settlement',

            self::ReservationReversal =>
                'Payout Reservation Reversal',

        };
    }
}
