<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Scheduled work lives here. This app boots through Application::configure(),
| which never loads App\Console\Kernel, so anything scheduled there is ignored.
| The server needs a cron entry running `php artisan schedule:run` each minute.
*/

// Devicon → technologies table, then Lucide → icons table 30 minutes later.
// Records flagged is_manual are never overwritten.
Schedule::command('technologies:sync')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/technologies-sync.log'));

Schedule::command('icons:sync')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/icons-sync.log'));

Schedule::command('outreach:check')->hourly();

// Daytime in Lagos, for emails held back earlier.
Schedule::command('outreach:send')->hourly()->between('9:00', '17:00')->timezone('Africa/Lagos');
