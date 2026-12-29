<?php

namespace Tests\Unit;

use App\Models\SavingsChallenge;
use App\Services\SavingsCompletionService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SavingsScheduledEndTest extends TestCase
{
    public function test_completion_boundary_is_day_after_scheduled_end_in_ghana(): void
    {
        $challenge = new SavingsChallenge();
        $challenge->forceFill(['end_date' => '2027-01-19']);
        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-19 23:59:59', 'Africa/Accra'));
            $this->assertFalse(SavingsCompletionService::scheduledEndPassed($challenge));
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-20 00:00:00', 'Africa/Accra'));
            $this->assertTrue(SavingsCompletionService::scheduledEndPassed($challenge));
            $challenge->forceFill(['end_date' => null]);
            $this->assertFalse(SavingsCompletionService::scheduledEndPassed($challenge));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
