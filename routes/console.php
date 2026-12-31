<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Schedule::command(
    'finance:reconcile --officer=1'
)
    ->dailyAt('01:00')
    ->timezone('Africa/Accra')
    ->withoutOverlapping();

// In-app savings notifications only. No financial writes or external messaging.
Schedule::command('customer:notifications-dispatch')
    ->everyFifteenMinutes()
    ->timezone('Africa/Accra')
    ->withoutOverlapping()
    ->when(fn () => (bool) config('customer_notifications.enabled'));
