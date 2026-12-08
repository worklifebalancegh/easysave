<?php

namespace App\Models\Concerns;

use RuntimeException;

trait PreventsFinancialMutation
{
    protected static function bootPreventsFinancialMutation(): void
    {
        static::updating(function () {
            throw new RuntimeException(
                'Financial records cannot be updated after creation.'
            );
        });

        static::deleting(function () {
            throw new RuntimeException(
                'Financial records cannot be deleted.'
            );
        });
    }
}
