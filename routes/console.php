<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly backup of the database, uploaded files and .env (docs/runbooks/backups.md).
// Times are Sri Lanka time, when the site is quiet. Needs the scheduler cron entry on the server.
Schedule::command('backup:clean')->dailyAt('01:00')->timezone('Asia/Colombo');
Schedule::command('backup:run')->dailyAt('01:30')->timezone('Asia/Colombo');
Schedule::command('backup:monitor')->dailyAt('09:00')->timezone('Asia/Colombo');
