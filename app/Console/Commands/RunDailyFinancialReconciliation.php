<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Finance\DailyFinancialReconciliationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Throwable;

class RunDailyFinancialReconciliation extends Command
{
    protected $signature = 'finance:reconcile
        {--date= : Reconciliation date YYYY-MM-DD}
        {--officer= : Authorized finance officer user ID}';

    protected $description =
        'Run internal financial reconciliation for a selected date';

    public function handle(
        DailyFinancialReconciliationService $service
    ): int {
        $officerId = $this->option('officer');

        if (!$officerId || !ctype_digit((string) $officerId)) {
            $this->error(
                'Provide an authorized officer using --officer=ID.'
            );

            return self::FAILURE;
        }

        $officer = User::query()->find($officerId);

        if (!$officer ||
            !$officer->can('finance.reconciliation.run')) {
            $this->error(
                'Officer is missing or not authorized.'
            );

            return self::FAILURE;
        }

        $dateValue = $this->option('date')
            ?: CarbonImmutable::now('Africa/Accra')
                ->subDay()
                ->toDateString();

        try {
            $date = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $dateValue,
                'Africa/Accra'
            );

            if (!$date || $date->format('Y-m-d') !== $dateValue) {
                throw new \InvalidArgumentException(
                    'Invalid date.'
                );
            }

            if ($date->greaterThan(
                CarbonImmutable::now('Africa/Accra')
            )) {
                throw new \InvalidArgumentException(
                    'Future dates are not allowed.'
                );
            }

        } catch (Throwable $e) {
            $this->error('Invalid --date. Use YYYY-MM-DD.');

            return self::FAILURE;
        }

        $lock = Cache::lock(
            'finance:reconcile:' . $dateValue,
            3600
        );

        if (!$lock->get()) {
            $this->error(
                'A reconciliation is already running for this date.'
            );

            return self::FAILURE;
        }

        try {
            $run = $service->run($officer, $date);

            $this->table(
                ['Metric', 'Value'],
                [
                    ['Run', $run->run_reference],
                    ['Date', $run->as_of_date],
                    ['Status', $run->status],
                    ['Checks', $run->total_checks],
                    ['Passed', $run->passed_checks],
                    ['Failed', $run->failed_checks],
                ]
            );

            return $run->status === 'completed'
                ? self::SUCCESS
                : self::FAILURE;

        } catch (Throwable $e) {
            report($e);

            $this->error(
                'Reconciliation failed. Review application logs.'
            );

            return self::FAILURE;

        } finally {
            $lock->release();
        }
    }
}
