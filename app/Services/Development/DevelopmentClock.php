<?php

namespace App\Services\Development;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DevelopmentClock
{
    public function enabled(): bool
    {
        return (bool) config(
            'development.payout_testing_enabled',
            false
        );
    }

    public function assertSafeEnvironment(): void
    {
        if (!app()->environment('local', 'testing')) {

            throw new RuntimeException(
                'Development testing is not allowed '
                .'in this environment.'
            );
        }

        if (!$this->enabled()) {

            throw new RuntimeException(
                'Development payout testing is disabled.'
            );
        }

        $database = DB::connection()
            ->getDatabaseName();

        if (!in_array(
            $database,
            config('development.allowed_databases', []),
            true
        )) {

            throw new RuntimeException(
                'Database is not approved for '
                .'development payout testing.'
            );
        }
    }

    public function simulatedDate(): ?CarbonImmutable
    {
        $date = config('development.simulated_date');

        if (!$date) {
            return null;
        }

        $this->assertSafeEnvironment();

        if (!preg_match(
            '/^\d{4}-\d{2}-\d{2}$/D',
            $date
        )) {

            throw new RuntimeException(
                'Simulated date must use YYYY-MM-DD.'
            );
        }

        $parsed = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $date,
            config('development.timezone', 'Africa/Accra')
        );

        if (!$parsed || $parsed->format('Y-m-d') !== $date) {

            throw new RuntimeException(
                'Invalid simulated date.'
            );
        }

        return $parsed->setTime(12, 0, 0);
    }

    public function apply(): void
    {
        $date = $this->simulatedDate();

        if (!$date) {
            return;
        }

        Carbon::setTestNow($date);

        \Carbon\Carbon::setTestNow($date);

        CarbonImmutable::setTestNow($date);
    }

    public function reset(): void
    {
        Carbon::setTestNow();

        \Carbon\Carbon::setTestNow();

        CarbonImmutable::setTestNow();
    }
}
