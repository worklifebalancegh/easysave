<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    public static function toPesewas(string $amount): int
    {
        if (!preg_match('/^\d{1,13}\.\d{2}$/D', $amount)) {
            throw new InvalidArgumentException(
                'Money must be a non-negative decimal with two places.'
            );
        }

        [$whole, $fraction] = explode('.', $amount);

        $value = ((int) $whole * 100) + (int) $fraction;

        if ($value > 999999999999999) {
            throw new InvalidArgumentException(
                'Amount exceeds DECIMAL(15,2) capacity.'
            );
        }

        return $value;
    }

    public static function toDecimal(int $pesewas): string
    {
        if ($pesewas < 0 || $pesewas > 999999999999999) {
            throw new InvalidArgumentException(
                'Amount is outside the supported range.'
            );
        }

        return intdiv($pesewas, 100)
            . '.'
            . str_pad(
                (string) ($pesewas % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }
}
