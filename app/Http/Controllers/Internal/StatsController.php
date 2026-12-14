<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\User;
use App\Services\Instance\InstanceStats;
use App\Services\Instance\SystemHealth;
use App\Support\Instance;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * What the hosting control plane needs to list, bill and monitor this
 * instance: version, mode, plan limits and their usage, last plugin activity,
 * queue state and disk use. Token-guarded by EnsureInternalToken.
 */
class StatsController extends Controller
{
    public function show(InstanceStats $stats, SystemHealth $health): JsonResponse
    {
        $system = $health->report();
        $counts = $stats->counts();
        $lastSeen = Account::query()->max('last_seen_at');

        return response()->json([
            'version' => config('runemanager.version'),
            'mode' => Instance::mode(),
            'configured' => Instance::isConfigured(),
            'managed' => config('runemanager.managed'),
            'read_only' => config('runemanager.read_only'),
            'registration_open' => config('runemanager.registration_open'),
            'member_limit' => config('runemanager.member_limit'),
            'users' => User::count(),
            'suspended_users' => User::query()->suspended()->count(),
            // `users` is what MEMBER_LIMIT caps; `members` counts users who
            // have linked an OSRS account.
            'accounts' => $counts['accounts'],
            'members' => $counts['members'],
            'last_plugin_activity_at' => $lastSeen ? Carbon::parse($lastSeen)->toIso8601String() : null,
            'failed_jobs' => $system['failed_jobs']['count'],
            'pending_jobs' => $system['pending_jobs']['count'],
            'storage' => $system['storage'],
        ]);
    }
}
