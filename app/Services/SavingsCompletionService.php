<?php

namespace App\Services;

use App\Enums\SavingsChallengeStatus as Status;
use App\Models\SavingsChallenge;
use App\Models\SavingsSchedule;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SavingsCompletionService
{
    public function completeIfFullyFunded(
        SavingsChallenge $challenge
    ): bool {

        if (DB::transactionLevel() < 1) {

            throw new RuntimeException(
                'Challenge completion requires a transaction.'
            );
        }

        $challenge = SavingsChallenge::query()
            ->lockForUpdate()
            ->findOrFail($challenge->id);

        if ($challenge->status !== Status::Active) {
            return false;
        }

        $schedules = SavingsSchedule::query()
            ->where(
                'savings_challenge_id',
                $challenge->id
            )
            ->orderBy('period_number')
            ->lockForUpdate()
            ->get();

        if ($schedules->isEmpty()) {
            return false;
        }

        $allPaid = $schedules->every(
            function ($schedule) {

                return $schedule->status === 'paid'

                    && Money::toPesewas(
                        (string) $schedule->expected_amount
                    ) > 0

                    && Money::toPesewas(
                        (string) $schedule->paid_amount
                    ) === Money::toPesewas(
                        (string) $schedule->expected_amount
                    );
            }
        );

        if (!$allPaid) {
            return false;
        }

        if ($challenge->fully_funded_at === null) {

            $challenge->forceFill([
                'fully_funded_at' => now(),
            ])->save();
        }

        if ($challenge->end_date === null) {

            throw new RuntimeException(
                'Savings challenge maturity date is missing.'
            );
        }

        $maturity = CarbonImmutable::parse(
            $challenge->end_date->format('Y-m-d'),
            'Africa/Accra'
        )->addDay()->startOfDay();

        if (
            CarbonImmutable::now('Africa/Accra')
                ->lessThan($maturity)
        ) {
            return false;
        }

        $challenge->forceFill([
            'status' => Status::Completed,
            'completed_at' => now(),
        ])->save();

        return true;
    }
}
