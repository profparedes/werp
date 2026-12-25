<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Alternative to the GitHub Actions cron for environments that run the scheduler.
Schedule::command('werp:expiration-alerts')
    ->dailyAt('11:00')
    ->timezone('UTC');
