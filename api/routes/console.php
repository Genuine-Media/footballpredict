<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled jobs (Lagos time). One cron entry runs them all:
|   * * * * * cd /path/to/api && php artisan schedule:run >> /dev/null 2>&1
| schedule:run stays up for the minute to run fp:live every 30 seconds; the long jobs run in
| the background so they never hold it up.
*/

$tz = config('footballpredict.site_timezone', 'Africa/Lagos');

// Every 2 hours by default, as on BetGenuine (1, 2 or 4 in admin Settings): fixtures and odds
// for the next 3 days, then the engine. Checked hourly; fp:cycle skips until the interval is up.
Schedule::command('fp:cycle')->hourly()->withoutOverlapping(30)->runInBackground();

// Lock tips and record page picks one hour before each kick-off.
Schedule::command('fp:freeze')->everyFiveMinutes()->withoutOverlapping(10);

// FootyStats full-time scores → settle picks and slips → hit rates.
Schedule::command('fp:settle')->everyFifteenMinutes()->withoutOverlapping(15)->runInBackground();

// In-play scores from API-Football while matches are on (no calls when none are). A match that
// ends is graded in the same run, and matches past full time with no live result are asked of
// FootyStats one by one, so results land within a minute. Every 30 seconds by default
// (LIVE_SECONDS=60 for once a minute, to use fewer API-Football calls).
$live = Schedule::command('fp:live')->withoutOverlapping(2);
(int) config('footballpredict.live_seconds', 30) <= 30 ? $live->everyThirtySeconds() : $live->everyMinute();

// The day's slips, frozen once built.
Schedule::command('fp:build-slips')->dailyAt('07:00')->timezone($tz);

// Whole seasons once a night (late changes, new fixtures), then statistics.
Schedule::command('fp:import --full')->dailyAt('03:30')->timezone($tz)->withoutOverlapping(60)->runInBackground();
Schedule::command('fp:stats')->dailyAt('04:00')->timezone($tz)->runInBackground();

// New seasons appear in FootyStats over the summer.
Schedule::command('fp:sync-leagues')->weeklyOn(1, '03:00')->timezone($tz)->runInBackground();

// logos for leagues that don't have one yet (new leagues from the weekly sync)
Schedule::command('fp:league-logos')->dailyAt('03:15')->timezone($tz)->withoutOverlapping(30)->runInBackground();
