<?php

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

final class FinancialAccountIdentity
{
    public static function normalizeProvider(
        string $provider
    ): string {

        $provider = strtoupper(trim($provider));

        if ($provider === '') {
            throw new InvalidArgumentException(
                'Financial account provider is required.'
            );
        }

        return match ($provider) {

            'MTN',
            'MTN MOMO',
            'MTN MOBILE MONEY' => 'MTN',

            'TELECEL',
            'TELECEL CASH',
            'VODAFONE',
            'VODAFONE CASH' => 'TELECEL',

            'AT',
            'AT MONEY',
            'AIRTELTIGO',
            'AIRTELTIGO MONEY' => 'AT',

            default => $provider,
        };
    }

    public static function normalizeIdentifier(
        string $identifier,
        string $type
    ): string {

        $identifier = preg_replace(
            '/[\s\-]+/',
            '',
            trim($identifier)
        );

        if ($type === 'mobile_money') {

            if (str_starts_with($identifier, '+')) {
                $identifier = substr($identifier, 1);
            }

            if (preg_match('/^0\d{9}$/D', $identifier)) {

                $identifier = '233'
                    . substr($identifier, 1);
            }

            if (!preg_match('/^233\d{9}$/D', $identifier)) {

                throw new InvalidArgumentException(
                    'Invalid Ghana Mobile Money identifier.'
                );
            }

        } elseif ($type === 'bank') {

            if (!preg_match('/^\d{6,30}$/D', $identifier)) {

                throw new InvalidArgumentException(
                    'Invalid bank account identifier.'
                );
            }

        } else {

            throw new InvalidArgumentException(
                'Unsupported financial account type.'
            );
        }

        return $identifier;
    }

    public static function hash(
        string $provider,
        string $identifier,
        string $type
    ): string {

        return self::generateHash(
            self::normalizeProvider($provider),
            self::normalizeIdentifier($identifier, $type)
        );
    }

    /**
     * Compatibility with previously registered accounts.
     *
     * The original registration service used the stored
     * uppercase provider rather than the canonical alias.
     */
    public static function legacyHash(
        string $storedProvider,
        string $identifier,
        string $type
    ): string {

        return self::generateHash(
            strtoupper(trim($storedProvider)),
            self::normalizeIdentifier($identifier, $type)
        );
    }

    public static function matches(
        string $storedHash,
        string $storedProvider,
        string $identifier,
        string $type
    ): bool {

        $canonicalHash = self::hash(
            $storedProvider,
            $identifier,
            $type
        );

        if (hash_equals($storedHash, $canonicalHash)) {
            return true;
        }

        $legacyHash = self::legacyHash(
            $storedProvider,
            $identifier,
            $type
        );

        return hash_equals(
            $storedHash,
            $legacyHash
        );
    }

    public static function mask(
        string $identifier,
        string $type
    ): string {

        $identifier = self::normalizeIdentifier(
            $identifier,
            $type
        );

        return str_repeat(
            '*',
            max(0, strlen($identifier) - 4)
        ) . substr($identifier, -4);
    }

    private static function generateHash(
        string $provider,
        string $identifier
    ): string {

        $key = config('finance.account_hmac_key');

        if (
            !is_string($key)
            || !preg_match('/^[a-f0-9]{64}$/i', $key)
        ) {

            throw new RuntimeException(
                'Invalid financial account HMAC configuration.'
            );
        }

        return hash_hmac(
            'sha256',
            $provider . ':' . $identifier,
            hex2bin($key)
        );
    }
}
