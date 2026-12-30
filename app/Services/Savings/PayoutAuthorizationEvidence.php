<?php

namespace App\Services\Savings;

final class PayoutAuthorizationEvidence
{
    public static function matches(?array $recorded, array $current): bool
    {
        $old = $recorded['integrity_fingerprint'] ?? null;
        $new = $current['integrity_fingerprint'] ?? null;

        return ($recorded['integrity_version'] ?? null) === 1
            && ($current['integrity_version'] ?? null) === 1
            && is_string($old)
            && is_string($new)
            && preg_match('/^[a-f0-9]{64}$/D', $old) === 1
            && preg_match('/^[a-f0-9]{64}$/D', $new) === 1
            && hash_equals($old, $new);
    }
}
