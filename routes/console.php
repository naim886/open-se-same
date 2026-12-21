<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Regenerate sitemap daily at 02:00 AM
Schedule::command('sitemap:generate')->dailyAt('02:00');

// Pull stock updates from the external stock management app every 5 minutes.
Schedule::command('stock-sync:pull')->everyFiveMinutes()->withoutOverlapping();
