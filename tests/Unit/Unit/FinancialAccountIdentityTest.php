<?php

namespace Tests\Unit\Unit;

use PHPUnit\Framework\TestCase;
use App\Support\FinancialAccountIdentity;
use InvalidArgumentException;

class FinancialAccountIdentityTest extends TestCase
{
    /**
     * A basic unit test example.
     */
     public function test_ghana_wallet_number_is_normalized(): void
     {
         $this->assertSame(
             '233241234567',
             FinancialAccountIdentity::normalizeIdentifier(
                 '0241234567',
                 'mobile_money'
             )
         );
     }

     public function test_equivalent_wallet_formats_have_same_hash(): void
     {
         config([
             'finance.account_hmac_key' => str_repeat('a', 64),
         ]);

         $first = FinancialAccountIdentity::hash(
             'MTN',
             '0241234567',
             'mobile_money'
         );

         $second = FinancialAccountIdentity::hash(
             'MTN MOMO',
             '+233241234567',
             'mobile_money'
         );

         $this->assertSame($first, $second);
     }

     public function test_different_providers_have_different_hashes(): void
     {
         config([
             'finance.account_hmac_key' => str_repeat('a', 64),
         ]);

         $first = FinancialAccountIdentity::hash(
             'MTN',
             '0241234567',
             'mobile_money'
         );

         $second = FinancialAccountIdentity::hash(
             'TELECEL',
             '0241234567',
             'mobile_money'
         );

         $this->assertNotSame($first, $second);
     }

     public function test_invalid_wallet_identifier_is_rejected(): void
     {
         $this->expectException(
             InvalidArgumentException::class
         );

         FinancialAccountIdentity::normalizeIdentifier(
             '12345',
             'mobile_money'
         );
     }

     public function test_bank_account_leading_zero_is_preserved(): void
     {
         $this->assertSame(
             '00123456789',
             FinancialAccountIdentity::normalizeIdentifier(
                 '00123456789',
                 'bank'
             )
         );
     }


public function test_legacy_provider_hash_remains_valid(): void
{
    config([
        'finance.account_hmac_key' =>
            str_repeat('a', 64),
    ]);

    $legacyHash = hash_hmac(
        'sha256',
        'MTN MOMO:233241234567',
        hex2bin(str_repeat('a', 64))
    );

    $this->assertTrue(
        FinancialAccountIdentity::matches(
            storedHash: $legacyHash,
            storedProvider: 'MTN MOMO',
            identifier: '0241234567',
            type: 'mobile_money'
        )
    );
}

public function test_legacy_hash_rejects_wrong_identifier(): void
{
    config([
        'finance.account_hmac_key' =>
            str_repeat('a', 64),
    ]);

    $legacyHash = hash_hmac(
        'sha256',
        'MTN MOMO:233241234567',
        hex2bin(str_repeat('a', 64))
    );

    $this->assertFalse(
        FinancialAccountIdentity::matches(
            storedHash: $legacyHash,
            storedProvider: 'MTN MOMO',
            identifier: '0241234568',
            type: 'mobile_money'
        )
    );
}

public function test_provider_aliases_generate_same_hash(): void
{
    config([
        'finance.account_hmac_key' =>
            str_repeat('a', 64),
    ]);

    $first = FinancialAccountIdentity::hash(
        'VODAFONE CASH',
        '0201234567',
        'mobile_money'
    );

    $second = FinancialAccountIdentity::hash(
        'TELECEL',
        '+233201234567',
        'mobile_money'
    );

    $this->assertSame($first, $second);
}

public function test_account_identifier_is_masked(): void
{
    $this->assertSame(
        '********4567',
        FinancialAccountIdentity::mask(
            '0241234567',
            'mobile_money'
        )
    );
}

public function test_bank_identifier_preserves_leading_zero(): void
{
    $this->assertSame(
        '00123456789',
        FinancialAccountIdentity::normalizeIdentifier(
            '00123456789',
            'bank'
        )
    );
}


}
