<?php

use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvatarController;
use App\Http\Controllers\Api\BankController;
use App\Http\Controllers\Api\ClanController;
use App\Http\Controllers\Api\CollectionLogController;
use App\Http\Controllers\Api\CombatAchievementController;
use App\Http\Controllers\Api\DiaryController;
use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\FeedScreenshotController;
use App\Http\Controllers\Api\GroupBankController;
use App\Http\Controllers\Api\HeartbeatController;
use App\Http\Controllers\Api\HiscoreController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\LootController;
use App\Http\Controllers\Api\LootingBagController;
use App\Http\Controllers\Api\PluginFeedController;
use App\Http\Controllers\Api\PluginMetaController;
use App\Http\Controllers\Api\PositionController;
use App\Http\Controllers\Api\QuestController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\VitalsController;
use App\Http\Controllers\UserResourcePackController;
use App\Http\Middleware\EnsurePluginCompatible;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// The plugin version contract: what this site accepts. Unauthenticated and
// exempt from the 426 check, so any plugin build can read it first. It never
// needs a session, and a publicly cacheable response must not set cookies,
// so Sanctum's stateful-SPA middleware is left out too.
Route::get('/plugin/meta', [PluginMetaController::class, 'show'])
    ->middleware('throttle:plugin-meta')
    ->withoutMiddleware([EnsurePluginCompatible::class, EnsureFrontendRequestsAreStateful::class])
    ->name('api.plugin.meta');

// Throttled with Fortify's named `login` limiter (5/min per email + IP, defined
// in FortifyServiceProvider). The api middleware group carries no throttle of
// its own, and sharing the limiter with the web login means one credential has
// one budget across both surfaces.
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('api.login');

// Every route below carries a per-route `throttle:plugin-*` ceiling; the
// limits and the plugin cadences behind them are in AppServiceProvider.
// `verified` also covers a web session reaching these routes through
// statefulApi(), not only tokens (a no-op while EMAIL_VERIFICATION is off).
Route::middleware([
    'auth:sanctum',
    'verified',
])->group(function () {
    Route::get('/me', [AuthController::class, 'me'])->middleware('throttle:plugin-poll');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('throttle:plugin-poll')->name('api.logout');

    /*
     * Plugin push endpoints. The OSRS account is resolved by the plugin.account
     * middleware from the X-Account-Hash + X-Account-Username headers, not from
     * the URL — usernames change but the hash is stable.
     */
    Route::middleware('plugin.account')->prefix('/plugin')->group(function () {
        Route::put('/inventory', [InventoryController::class, 'update'])->middleware('throttle:plugin-snapshot')->name('api.plugin.inventory');
        Route::put('/bank', [BankController::class, 'update'])->middleware('throttle:plugin-snapshot')->name('api.plugin.bank');
        // Shared Group Ironman group bank (GROUP mode); singleton, overwritten.
        Route::put('/group-bank', [GroupBankController::class, 'update'])->middleware('throttle:plugin-snapshot')->name('api.plugin.group-bank');
        Route::put('/equipment', [EquipmentController::class, 'update'])->middleware('throttle:plugin-snapshot')->name('api.plugin.equipment');
        Route::put('/quests', [QuestController::class, 'update'])->middleware('throttle:plugin-snapshot')->name('api.plugin.quests');
        // Achievement Diary completion snapshot.
        Route::put('/diaries', [DiaryController::class, 'update'])->middleware('throttle:plugin-snapshot')->name('api.plugin.diaries');
        // Combat Achievement points + per-tier status snapshot,
        // plus a live task-unlock that records a feed event.
        Route::put('/combat-achievements', [CombatAchievementController::class, 'update'])
            ->middleware('throttle:plugin-snapshot')->name('api.plugin.combat-achievements');
        Route::post('/combat-achievements/unlock', [CombatAchievementController::class, 'unlock'])
            ->middleware('throttle:plugin-events')->name('api.plugin.combat-achievements.unlock');
        // Collection-log slot unlock → live feed (the full log is
        // pulled from TempleOSRS, not pushed).
        Route::post('/collection-log/unlock', [CollectionLogController::class, 'unlock'])
            ->middleware('throttle:plugin-events')->name('api.plugin.collection-log.unlock');
        // Simple plugin-detected notable events (pet/death/reward).
        Route::post('/feed', [PluginFeedController::class, 'store'])->middleware('throttle:plugin-events')->name('api.plugin.feed');
        // A clean screenshot attached to the matching feed event.
        Route::post('/feed/screenshot', [FeedScreenshotController::class, 'store'])
            ->middleware('throttle:plugin-heavy')->name('api.plugin.feed.screenshot');
        Route::put('/looting-bag', [LootingBagController::class, 'update'])->middleware('throttle:plugin-snapshot')->name('api.plugin.looting-bag');
        // Loot is append-only — POST, not the snapshot PUT used by the others.
        Route::post('/loot', [LootController::class, 'store'])->middleware('throttle:plugin-events')->name('api.plugin.loot');
        // Player 3D model from the RuneLite plugin (multipart OBJ + MTL).
        Route::post('/avatar', [AvatarController::class, 'update'])->middleware('throttle:plugin-heavy')->name('api.plugin.avatar');
        // Presence ping — stamps last_seen_at; "online" is derived from it.
        Route::put('/heartbeat', [HeartbeatController::class, 'update'])->middleware('throttle:plugin-live')->name('api.plugin.heartbeat');
        // Live Map position push — latest WorldPoint while sharing is enabled.
        Route::put('/position', [PositionController::class, 'update'])->middleware('throttle:plugin-live')->name('api.plugin.position');
        // Live status-orb values (HP/prayer/run/special) for the Account Show orbs.
        Route::put('/vitals', [VitalsController::class, 'update'])->middleware('throttle:plugin-live')->name('api.plugin.vitals');
        // Current in-game activity (Discord-plugin style) for the account cards/header.
        Route::put('/status', [StatusController::class, 'update'])->middleware('throttle:plugin-live')->name('api.plugin.status');
        // Ask the server to refresh stats (skills/bosses/clues) from
        // the official OSRS hiscores. Part of the login full-account snapshot.
        Route::put('/hiscores', [HiscoreController::class, 'sync'])->middleware('throttle:plugin-heavy')->name('api.plugin.hiscores');
        // In-game clan name + rank; mirrors onto website roles in CLAN mode.
        Route::put('/clan', [ClanController::class, 'update'])->middleware('throttle:plugin-snapshot')->name('api.plugin.clan');
        // In-game announcements: pull unacknowledged, then ack each.
        Route::get('/announcements', [AnnouncementController::class, 'index'])->middleware('throttle:plugin-poll')->name('api.plugin.announcements');
        Route::put('/announcements/{announcement}/acknowledge', [AnnouncementController::class, 'acknowledge'])
            ->middleware('throttle:plugin-poll')->name('api.plugin.announcements.acknowledge');
    });

    // The owner's clan roster push. Outside plugin.account: it
    // bootstraps accounts (incl. the owner's own) from nothing, so it must not
    // require the owner's account to already be resolved. Admin-gated in
    // StoreClanRosterRequest::authorize().
    Route::post('/plugin/clan/roster', [ClanController::class, 'roster'])->middleware('throttle:plugin-snapshot')->name('api.plugin.clan.roster');

    // Resource pack is a user preference (not OSRS-account-scoped), so it
    // sits outside the plugin.account middleware. Plugin pushes a pack name;
    // backend resolves to an id and writes users.resource_pack_id.
    Route::put('/plugin/resource-pack', [UserResourcePackController::class, 'updateFromPlugin'])
        ->middleware('throttle:plugin-snapshot')->name('api.plugin.resource-pack');
});
