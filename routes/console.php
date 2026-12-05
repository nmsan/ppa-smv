<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Task reminders for event committees: due tomorrow, and overdue. Sent once per task and due date.
Schedule::command('events:send-due-notices')->dailyAt('07:00')->withoutOverlapping();
