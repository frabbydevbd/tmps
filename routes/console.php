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

// In-app reminders for tasks due tomorrow or overdue; each goes out once.
Schedule::command('tasks:send-due-reminders')->dailyAt('08:00')->withoutOverlapping();

// Meetings: keep open-ended series generated ahead, and remind people before
// a meeting starts. Both commands are idempotent.
Schedule::command('meetings:extend-series')->daily()->withoutOverlapping();
Schedule::command('meetings:send-reminders')->everyFiveMinutes()->withoutOverlapping();
// Meeting requests: close those reaching their start unconfirmed, remind organizers a day before.
Schedule::command('meetings:process-requests')->everyFifteenMinutes()->withoutOverlapping();
// Overdue action items: owner first, managers later; each level goes out once per due date.
Schedule::command('meetings:escalate-overdue-actions')->dailyAt('08:30')->withoutOverlapping();

// Scheduled report emails; each schedule's next run moves before it is sent.
Schedule::command('reports:send-scheduled')->everyFifteenMinutes()->withoutOverlapping();
