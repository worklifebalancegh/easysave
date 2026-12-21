<?php

namespace App\Console\Commands;

use App\Services\Development\DevelopmentClock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DevelopmentClockStatus extends Command
{
    protected $signature = 'dev:clock';

    protected $description =
        'Display the development application clock';

    public function handle(
        DevelopmentClock $clock
    ): int {

        $clock->assertSafeEnvironment();

        $this->table(
            ['Property', 'Value'],
            [
                [
                    'Environment',
                    app()->environment(),
                ],
                [
                    'Database',
                    DB::connection()->getDatabaseName(),
                ],
                [
                    'Simulation',
                    config('development.simulated_date')
                        ? 'ACTIVE'
                        : 'INACTIVE',
                ],
                [
                    'Real system time',
                    gmdate('Y-m-d H:i:s').' UTC',
                ],
                [
                    'Application time',
                    now('Africa/Accra')
                        ->format('Y-m-d H:i:s'),
                ],
            ]
        );

        return self::SUCCESS;
    }
}
