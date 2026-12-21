<?php

namespace App\Console\Commands;

use App\Models\SavingsChallenge;
use App\Services\Development\DevelopmentClock;
use App\Services\Finance\CustomerLiabilityService;
use App\Services\Savings\SavingsPayoutEligibilityService;
use Illuminate\Console\Command;

class InspectDevelopmentPayout extends Command
{
    protected $signature =
        'dev:payout-inspect {challenge}';

    protected $description =
        'Inspect a development savings payout scenario';

    public function handle(
        DevelopmentClock $clock,
        CustomerLiabilityService $liability,
        SavingsPayoutEligibilityService $eligibility
    ): int {

        $clock->assertSafeEnvironment();

        $challenge = SavingsChallenge::query()
            ->with(['user', 'maturity'])
            ->findOrFail(
                $this->argument('challenge')
            );

        $scheduleCount = $challenge
            ->schedules()
            ->count();

        $fundedSchedules = $challenge
            ->schedules()
            ->where('expected_amount', '>', 0)
            ->whereColumn(
                'paid_amount',
                'expected_amount'
            )
            ->count();

        $ledgerBalance = $liability->balance(
            $challenge->user_id,
            $challenge->id
        );

        $this->table(
            ['Property', 'Value'],
            [
                [
                    'Challenge ID',
                    $challenge->id,
                ],
                [
                    'Customer',
                    $challenge->user->name,
                ],
                [
                    'Challenge',
                    $challenge->name,
                ],
                [
                    'Status',
                    $challenge->status->value,
                ],
                [
                    'Start date',
                    $challenge->start_date
                        ->format('Y-m-d'),
                ],
                [
                    'Final scheduled date',
                    $challenge->end_date
                        ->format('Y-m-d'),
                ],
                [
                    'Application date',
                    now('Africa/Accra')
                        ->format('Y-m-d'),
                ],
                [
                    'Savings target',
                    $challenge->target_amount,
                ],
                [
                    'Recorded contributions',
                    $challenge->total_contributed,
                ],
                [
                    'Customer ledger balance',
                    $ledgerBalance,
                ],
                [
                    'Scheduled periods',
                    $scheduleCount,
                ],
                [
                    'Fully funded periods',
                    $fundedSchedules,
                ],
                [
                    'Maturity record',
                    $challenge->maturity
                        ? 'Available'
                        : 'Not available',
                ],
            ]
        );

        $assessment = $eligibility->assess(
            $challenge
        );

        $this->newLine();

        if ($assessment['eligible'] ?? false) {

            $this->info(
                'PAYOUT ELIGIBILITY: PASSED'
            );

        } else {

            $this->warn(
                'PAYOUT ELIGIBILITY: BLOCKED'
            );
        }

        $this->line(
            json_encode(
                $assessment,
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            )
        );

        return self::SUCCESS;
    }
}
