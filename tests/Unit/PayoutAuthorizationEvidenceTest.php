<?php

namespace Tests\Unit;

use App\Services\Savings\PayoutAuthorizationEvidence;
use PHPUnit\Framework\TestCase;

class PayoutAuthorizationEvidenceTest extends TestCase
{
    public function test_matching_versioned_digest_is_required(): void
    {
        $valid = ['integrity_version' => 1, 'integrity_fingerprint' => str_repeat('a', 64)];
        self::assertTrue(PayoutAuthorizationEvidence::matches($valid, $valid + ['assessed_at' => 'later']));
        self::assertFalse(PayoutAuthorizationEvidence::matches(null, $valid));
        self::assertFalse(PayoutAuthorizationEvidence::matches(['integrity_fingerprint' => str_repeat('a', 64)], $valid));
        self::assertFalse(PayoutAuthorizationEvidence::matches(array_replace($valid, ['integrity_version' => 2]), $valid));
        self::assertFalse(PayoutAuthorizationEvidence::matches(array_replace($valid, ['integrity_fingerprint' => str_repeat('b', 64)]), $valid));
        self::assertFalse(PayoutAuthorizationEvidence::matches(['integrity_version' => 1, 'integrity_fingerprint' => 'bad'], ['integrity_version' => 1, 'integrity_fingerprint' => 'bad']));
    }
}
