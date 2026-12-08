<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled jobs (Lagos time). One cron entry runs them all:
|   * * * * * cd /path/to/api && php artisan schedule:run >> /dev/null 2>&1
*/

$tz = config('footballpredict.site_timezone', 'Africa/Lagos');

// Every 2 hours by default, as on BetGenuine (1, 2 or 4 in admin Settings): fixtures and odds
// for the next 3 days, then the engine. Checked hourly; fp:cycle skips until the interval is up.
Schedule::command('fp:cycle')->hourly()->withoutOverlapping(30);

// Lock tips and record page picks one hour before each kick-off.
Schedule::command('fp:freeze')->everyFiveMinutes()->withoutOverlapping(10);

// FootyStats full-time scores → settle picks and slips → hit rates.
Schedule::command('fp:settle')->everyFifteenMinutes()->withoutOverlapping(15);

// In-play scores from API-Football while matches are on (does nothing when none are).
Schedule::command('fp:live')->everyMinute()->withoutOverlapping(2);

// The day's slips, frozen once built.
Schedule::command('fp:build-slips')->dailyAt('07:00')->timezone($tz);

// Whole seasons once a night (late changes, new fixtures), then statistics.
Schedule::command('fp:import --full')->dailyAt('03:30')->timezone($tz)->withoutOverlapping(60);
Schedule::command('fp:stats')->dailyAt('04:00')->timezone($tz);

// New seasons appear in FootyStats over the summer.
Schedule::command('fp:sync-leagues')->weeklyOn(1, '03:00')->timezone($tz);

// logos for leagues that don't have one yet (new leagues from the weekly sync)
Schedule::command('fp:league-logos')->dailyAt('03:15')->timezone($tz)->withoutOverlapping(30);
