<?php

use App\Support\Instance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schedule;

// Shifts the fixed-time jobs so many tenants don't hit TempleOSRS / WOM /
// GitHub at the same minute. Config only, so it never needs the database.
$offset = (int) config('runemanager.schedule_offset_minutes');
$at = fn (string $time): string => Carbon::createFromFormat('H:i', $time)->addMinutes($offset)->format('H:i');

// Admin-configurable hiscores refresh cadence. console.php is
// re-evaluated each `schedule:run`, so a changed setting takes effect next tick.
Schedule::command('hiscores:sync')
    ->cron(Instance::hiscoreRefreshCron())
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('collection-log:sync')
    ->dailyAt($at('00:00'))
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('resourcepack:update')
    ->dailyAt($at('00:00'))
    ->withoutOverlapping()
    ->runInBackground();

if (config('runemanager.items_sync')) {
    Schedule::command('items:sync')
        ->weeklyOn(0, $at('00:00'))
        ->withoutOverlapping()
        ->runInBackground();
}

// Trails the hiscores sweep, whose fresh XP is what marks a WOM row stale.
// Whether the integration is on is checked inside the command, so this
// registration never reads the settings table.
Schedule::command('wom:sync')
    ->dailyAt($at('05:00'))
    ->withoutOverlapping()
    ->runInBackground();

// Thins daily points older than 400 days to one per ISO week. Registered
// without reading settings, like every schedule here.
Schedule::command('wom:compact-snapshots')
    ->weeklyOn(0, $at('05:30'))
    ->withoutOverlapping()
    ->runInBackground();

// Drops plugin traffic metadata older than PrunePluginRequests::RETENTION_DAYS.
Schedule::command('plugin-traffic:prune')
    ->dailyAt($at('04:30'))
    ->withoutOverlapping()
    ->runInBackground();
