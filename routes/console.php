<?php

use App\Jobs\RecordQueueHeartbeat;
use App\Services\Instance\RuntimeHealth;
use App\Support\Instance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Heartbeats for /internal/health: this tick proves the scheduler runs, and
// the job proves a queue worker picks work up (RuntimeHealth reads both).
// Only registered where the control plane can read them (an internal token
// is configured), so a self-hosted queue isn't fed a job a minute for nothing.
if (config('runemanager.internal_token')) {
    Schedule::call(fn () => Cache::forever(RuntimeHealth::SCHEDULER_KEY, now()->timestamp))
        ->everyMinute()
        ->name('health:scheduler-heartbeat');
    Schedule::job(new RecordQueueHeartbeat)->everyMinute()->name('health:queue-heartbeat');
}

// A read-only instance (a cancelled subscription's grace period) keeps its
// data as it is: no syncs and no calls to outside services. Purely local
// housekeeping (the plugin-traffic prune at the bottom) still runs.
$syncing = ! config('runemanager.read_only');

// Shifts the fixed-time jobs so many tenants don't hit TempleOSRS / WOM /
// GitHub at the same minute. Config only, so it never needs the database.
$offset = (int) config('runemanager.schedule_offset_minutes');
$at = fn (string $time): string => Carbon::createFromFormat('H:i', $time)->addMinutes($offset)->format('H:i');

if ($syncing) {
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
}

// Drops plugin traffic metadata older than PrunePluginRequests::RETENTION_DAYS.
Schedule::command('plugin-traffic:prune')
    ->dailyAt($at('04:30'))
    ->withoutOverlapping()
    ->runInBackground();
