<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Ends matches idle for longer than GAME_INACTIVITY_MINUTES (default 60). Runs in the scheduler container.
Schedule::command('matches:end-inactive')->everyMinute()->withoutOverlapping();
