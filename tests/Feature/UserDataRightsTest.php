<?php

use App\Enums\AccountTypesEnum;
use App\Helpers\SettingHelper;
use App\Models\Account;
use App\Models\AccountHiscore;
use App\Models\Bank;
use App\Models\Equipment;
use App\Models\FeedEvent;
use App\Models\Loot;
use App\Models\PluginRequest;
use App\Models\Quest;
use App\Models\User;
use App\Models\WomDailySnapshot;
use App\Support\Instance;
use App\Support\Roles;
use Illuminate\Support\Facades\Storage;

/**
 * An account with one row or document in each kind of store DeleteAccount
 * clears, plus a screenshot file.
 */
function accountWithGameData(?User $user, string $username): Account
{
    $account = Account::factory()->create(['user_id' => $user?->id, 'username' => $username]);

    AccountHiscore::factory()->for($account)->create();
    Equipment::factory()->for($account)->create();
    FeedEvent::factory()->for($account)->lootDrop()->create(['screenshot_path' => "feed-screenshots/{$username}.png"]);
    Storage::disk('local')->put("feed-screenshots/{$username}.png", 'png');
    Bank::factory()->create(['account_id' => $account->id]);
    Quest::factory()->create(['account_id' => $account->id]);
    Loot::factory()->create(['account_id' => $account->id]);
    WomDailySnapshot::create(['account_id' => $account->id, 'date' => '2026-10-01', 'exp' => 1]);
    PluginRequest::create(['account_id' => $account->id, 'user_id' => $user?->id, 'route' => 'api.bank']);

    return $account;
}

/** @return array<string, int> */
function gameDataCounts(int $accountId): array
{
    return collect([AccountHiscore::class, Equipment::class, FeedEvent::class, Bank::class, Quest::class, Loot::class, WomDailySnapshot::class, PluginRequest::class])
        ->mapWithKeys(fn (string $model) => [class_basename($model) => $model::where('account_id', $accountId)->count()])
        ->all();
}

beforeEach(function () {
    Roles::sync();
    $this->user = tap(User::factory()->withPersonalTeam()->create())->assignRole(Roles::USER);
    $this->account = accountWithGameData($this->user, 'Leaver');
    $this->other = accountWithGameData(null, 'Stayer');
});

it('deletes the user\'s game data with the account when asked', function () {
    $this->actingAs($this->user)
        ->delete(route('current-user.destroy'), ['password' => 'password', 'delete_game_data' => true])
        ->assertSessionHasNoErrors();

    expect($this->user->fresh())->toBeNull()
        ->and(Account::find($this->account->id))->toBeNull()
        ->and(Account::where('username', 'Leaver')->exists())->toBeFalse()
        ->and(array_sum(gameDataCounts($this->account->id)))->toBe(0)
        ->and(gameDataCounts($this->other->id))->each->toBe(1);
    Storage::disk('local')->assertMissing('feed-screenshots/Leaver.png');
    Storage::disk('local')->assertExists('feed-screenshots/Stayer.png');
});

it('leaves a bare roster stub in its place in clan mode', function () {
    SettingHelper::setSetting('instance_mode', Instance::MODE_CLAN);
    $this->account->forceFill(['clan_rank' => 3, 'clan_title' => 'Sergeant', 'account_hash' => '123'])->save();

    $this->actingAs($this->user)
        ->delete(route('current-user.destroy'), ['password' => 'password', 'delete_game_data' => true])
        ->assertSessionHasNoErrors();

    $stub = Account::where('username', 'Leaver')->sole();

    expect($stub->user_id)->toBeNull()
        ->and($stub->account_hash)->toBeNull()
        ->and($stub->clan_rank)->toBe(3)
        ->and($stub->clan_title)->toBe('Sergeant')
        ->and(array_sum(gameDataCounts($this->account->id)))->toBe(0)
        ->and(array_sum(gameDataCounts($stub->id)))->toBe(0);
});

it('does not add an account the clan roster never had to it', function () {
    SettingHelper::setSetting('instance_mode', Instance::MODE_CLAN);

    $this->actingAs($this->user)
        ->delete(route('current-user.destroy'), ['password' => 'password', 'delete_game_data' => true])
        ->assertSessionHasNoErrors();

    expect(Account::where('username', 'Leaver')->exists())->toBeFalse();
});

it('keeps the account type on the roster stub in group mode', function () {
    SettingHelper::setSetting('instance_mode', Instance::MODE_GROUP);
    $this->account->forceFill(['account_type' => AccountTypesEnum::HARDCORE_IRONMAN])->save();

    $this->actingAs($this->user)
        ->delete(route('current-user.destroy'), ['password' => 'password', 'delete_game_data' => true])
        ->assertSessionHasNoErrors();

    $stub = Account::where('username', 'Leaver')->sole();

    expect($stub->user_id)->toBeNull()
        ->and($stub->account_type)->toBe(AccountTypesEnum::HARDCORE_IRONMAN)
        ->and(array_sum(gameDataCounts($stub->id)))->toBe(0);
});

it('erases the user\'s plugin request log even without the option', function () {
    PluginRequest::create(['login_email' => $this->user->email, 'route' => 'api.login']);
    PluginRequest::create(['login_email' => 'someone@else.test', 'route' => 'api.login']);

    $this->actingAs($this->user)
        ->delete(route('current-user.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors();

    expect(PluginRequest::where('user_id', $this->user->id)->count())->toBe(0)
        ->and(PluginRequest::where('login_email', $this->user->email)->count())->toBe(0)
        ->and(PluginRequest::where('login_email', 'someone@else.test')->count())->toBe(1);
});

it('never erases game data from the admin user page', function () {
    $this->actingAs(adminUser())
        ->delete(route('admin.users.destroy', $this->user), ['delete_game_data' => true])
        ->assertRedirect();

    expect($this->user->fresh())->toBeNull()
        ->and($this->account->fresh()->user_id)->toBeNull()
        ->and(gameDataCounts($this->account->id))->toMatchArray(['Bank' => 1, 'Loot' => 1]);
});

it('keeps the game data as an unclaimed account without the option', function () {
    $this->actingAs($this->user)
        ->delete(route('current-user.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors();

    expect($this->user->fresh())->toBeNull()
        ->and($this->account->fresh()->user_id)->toBeNull()
        ->and(gameDataCounts($this->account->id))->toMatchArray(['Bank' => 1, 'Quest' => 1, 'Loot' => 1, 'FeedEvent' => 1]);
});

it('exports the user\'s data without secrets', function () {
    $this->user->forceFill(['two_factor_secret' => encrypt('totp-secret'), 'two_factor_recovery_codes' => encrypt('codes')])->save();
    $this->user->createToken('plugin');
    PluginRequest::create(['login_email' => $this->user->email, 'route' => 'api.login']);

    $response = $this->actingAs($this->user)->get(route('user.data-export'))->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('attachment');

    $body = $response->getContent();
    $data = json_decode($body, true);

    expect($data)->toHaveKeys(['user', 'roles', 'sessions', 'api_tokens', 'calendar_rsvps', 'plugin_requests', 'accounts'])
        ->and($data['user']['email'])->toBe($this->user->email)
        ->and($data['api_tokens'][0])->toHaveKey('name', 'plugin')->not->toHaveKey('token')
        ->and($data['plugin_requests'])->toHaveCount(2)
        ->and($data['accounts'])->toHaveCount(1)
        ->and($data['accounts'][0])->toHaveKeys(['username', 'hiscore', 'equipment', 'feed_events', 'bank', 'quests', 'loot', 'wise_old_man'])
        ->and($data['accounts'][0]['username'])->toBe('Leaver')
        ->and($data['accounts'][0]['bank'])->toHaveCount(1)
        ->and($data['accounts'][0]['feed_events'][0]['has_screenshot'])->toBeTrue()
        ->and($body)->not->toContain('Stayer')
        ->and($body)->not->toContain($this->user->password)
        ->and($body)->not->toContain('two_factor_secret')
        ->and($body)->not->toContain('two_factor_recovery_codes')
        ->and($body)->not->toContain('remember_token');
});

it('requires a login to export', function () {
    $this->get(route('user.data-export'))->assertRedirect(route('login'));
});
