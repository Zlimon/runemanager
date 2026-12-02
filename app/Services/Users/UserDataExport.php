<?php

namespace App\Services\Users;

use App\Models\Account;
use App\Models\Bank;
use App\Models\CalendarEventRsvp;
use App\Models\CollectionLog;
use App\Models\FeedEvent;
use App\Models\Inventory;
use App\Models\Loot;
use App\Models\LootingBag;
use App\Models\PluginRequest;
use App\Models\Quest;
use App\Models\User;
use App\Models\WomDailySnapshot;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Everything the instance holds about one user, for the profile page's
 * "Download your data" (GDPR Art. 20): the user row, their sessions, API
 * tokens and plugin request log, and each OSRS account they have claimed with
 * every table and Mongo collection keyed to it. Mirrors the list in
 * DeleteAccount. Secrets (password hash, remember token, two-factor secret
 * and recovery codes, token hashes) are never included; screenshots are
 * listed by event, not attached.
 */
class UserDataExport
{
    /** Never exported, even if a model stops hiding one of them. */
    private const SECRETS = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** @return array<string, mixed> */
    public function build(User $user): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'site' => config('app.url'),
            'user' => Arr::except($user->attributesToArray(), self::SECRETS),
            'roles' => $user->getRoleNames()->all(),
            'sessions' => $this->sessions($user),
            'api_tokens' => $user->tokens()->get()
                ->map(fn (PersonalAccessToken $token): array => $token->only(['name', 'abilities', 'last_used_at', 'expires_at', 'created_at']))
                ->all(),
            'calendar_rsvps' => CalendarEventRsvp::query()->where('user_id', $user->id)->get()->toArray(),
            'plugin_requests' => PluginRequest::where('user_id', $user->id)->orWhere('login_email', $user->email)->get()->toArray(),
            'accounts' => $user->account()->get()->map(fn (Account $account): array => $this->account($account))->all(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function sessions(User $user): array
    {
        return DB::table('sessions')->where('user_id', $user->id)
            ->get(['ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session): array => (array) $session)
            ->all();
    }

    /** @return array<string, mixed> */
    private function account(Account $account): array
    {
        $byAccount = fn (string $model): array => $model::where('account_id', $account->id)->get()->toArray();

        return [
            ...$account->attributesToArray(),
            'hiscore' => $account->hiscore()->first()?->toArray(),
            'diary' => $account->diary()->first()?->toArray(),
            'combat_achievements' => $account->combatAchievement()->first()?->toArray(),
            'equipment' => $account->equipment()->first()?->toArray(),
            'username_history' => $account->usernameHistory()->get()->toArray(),
            'wise_old_man' => [
                'player' => $account->womPlayer()->first()?->toArray(),
                'achievements' => $account->womAchievements()->get()->toArray(),
                'records' => $account->womRecords()->get()->toArray(),
                'daily_snapshots' => $byAccount(WomDailySnapshot::class),
            ],
            'feed_events' => $account->feedEvents()->get()
                ->map(fn (FeedEvent $event): array => [...$event->toArray(), 'has_screenshot' => $event->screenshot_path !== null])
                ->all(),
            'bank' => $byAccount(Bank::class),
            'inventory' => $byAccount(Inventory::class),
            'looting_bag' => $byAccount(LootingBag::class),
            'quests' => $byAccount(Quest::class),
            'collection_log' => $byAccount(CollectionLog::class),
            'loot' => $byAccount(Loot::class),
        ];
    }
}
