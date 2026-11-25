<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily portfolio scan at 7am New Zealand time. The timezone handles daylight saving,
// so it stays 7am NZ in summer (NZDT) and winter (NZST).
Schedule::command('watchdog:scan')
    ->dailyAt('07:00')
    ->timezone(Config::string('watchdog.timezone'))
    ->withoutOverlapping();
