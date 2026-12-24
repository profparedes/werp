<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Alternativa ao cron do GitHub Actions para ambientes que executem o scheduler.
Schedule::command('werp:expiration-alerts')
    ->dailyAt('11:00')
    ->timezone('UTC');
