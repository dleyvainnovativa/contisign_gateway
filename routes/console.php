<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks (run by `php artisan schedule:run` from cron each minute)
|--------------------------------------------------------------------------
*/

// Enqueue eligible documents within the per-minute rate budget.
Schedule::command('gateway:dispatch')
    ->everyMinute()
    ->withoutOverlapping();

// Crash recovery: route stuck in-flight documents to requires_review.
Schedule::command('gateway:recover')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Retention: prune heartbeats and old document events.
Schedule::command('gateway:prune')
    ->dailyAt('03:30');
