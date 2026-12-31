<?php

namespace App\Console\Commands;

use App\Services\Communication\SavingsNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class DispatchCustomerSavingsNotifications extends Command
{
    protected $signature = 'customer:notifications-dispatch {--dry-run : Count without creating notifications} {--customer= : Restrict to a customer ID}';
    protected $description = 'Create idempotent customer savings and payout inbox updates from committed records';

    public function handle(SavingsNotificationService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if (!$dryRun && !config('customer_notifications.enabled')) {
            $this->info('Customer savings notification delivery is disabled.');
            return self::SUCCESS;
        }

        $value = config('customer_notifications.start_at');
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value)) {
            $this->error('Set CUSTOMER_NOTIFICATIONS_START_AT to YYYY-MM-DD HH:MM:SS in Africa/Accra.');
            return self::FAILURE;
        }
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $value, 'Africa/Accra');
        } catch (\Exception) {
            $this->error('Invalid notification start timestamp.');
            return self::FAILURE;
        }
        if (!$start || $start->format('Y-m-d H:i:s') !== $value) {
            $this->error('Invalid notification start timestamp.');
            return self::FAILURE;
        }
        $customer = $this->option('customer');
        if ($customer !== null && (!ctype_digit((string) $customer) || (int) $customer <= 0)) {
            $this->error('Customer must be a positive integer ID.');
            return self::FAILURE;
        }

        $result = $service->dispatch(
            CarbonImmutable::now('Africa/Accra'), $start, $dryRun, $customer === null ? null : (int) $customer
        );
        $this->line(sprintf('Created: %d | Existing: %d | Would create: %d',
            $result['created'], $result['existing'], $result['would_create']));
        return self::SUCCESS;
    }
}
