<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hourly so each series' midnight is picked up in its own timezone; the
// command is idempotent, so overlapping or repeated runs are harmless.
Schedule::command('tasks:generate-recurring')->hourly()->withoutOverlapping();
