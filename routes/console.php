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

Schedule::command('savings:complete-matured')
    ->hourly()
    ->timezone('Africa/Accra')
    ->when(fn () => config('savings.automatic_completion_enabled', false))
    ->withoutOverlapping(120);
