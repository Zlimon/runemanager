<?php

use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;
use Laravel\Sanctum\Sanctum;

it('treats unverified users as verified while the flag is off', function () {
    config(['runemanager.email_verification' => false]);
    $user = User::factory()->unverified()->create();

    expect($user->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($user)->getJson(route('dashboard'))->assertOk();
});

it('blocks verified pages for unverified users when the flag is on', function () {
    config(['runemanager.email_verification' => true]);

    $this->actingAs(User::factory()->unverified()->create())
        ->getJson(route('dashboard'))
        ->assertForbidden();

    $this->actingAs(User::factory()->create())
        ->getJson(route('dashboard'))
        ->assertOk();
});

it('refuses a plugin login from an unverified user when the flag is on', function () {
    config(['runemanager.email_verification' => true]);
    $user = User::factory()->unverified()->create(['password' => 'correct-horse']);

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'correct-horse'])
        ->assertForbidden()
        ->assertJsonPath('message', 'Verify your email address on the website before logging in from the plugin.');
});

it('lets an unverified user log in from the plugin while the flag is off', function () {
    config(['runemanager.email_verification' => false]);
    $user = User::factory()->unverified()->create(['password' => 'correct-horse']);

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'correct-horse'])
        ->assertSuccessful()
        ->assertJsonStructure(['access_token']);
});

it('marks existing users as verified when migrating', function () {
    $user = User::factory()->unverified()->create();

    $migration = require database_path('migrations/2026_10_14_204646_mark_existing_users_email_verified.php');
    $migration->up();

    expect(DB::table('users')->where('id', $user->id)->value('email_verified_at'))->not->toBeNull();
});

it('redirects an unverified user to the verification notice when the routes are on', function () {
    if (! Features::enabled(Features::emailVerification())) {
        $this->markTestSkipped('Runs with EMAIL_VERIFICATION=true (see the CI workflow).');
    }

    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));
});

it('refuses the plugin API to an unverified user when the flag is on', function () {
    config(['runemanager.email_verification' => true]);
    Sanctum::actingAs(User::factory()->unverified()->create());

    $this->getJson('/api/me')->assertForbidden();
});

it('lets an unverified user use the plugin API while the flag is off', function () {
    config(['runemanager.email_verification' => false]);
    Sanctum::actingAs(User::factory()->unverified()->create());

    $this->getJson('/api/me')->assertOk();
});

it('refuses the live broadcast channels to an unverified user when the flag is on', function () {
    config(['runemanager.email_verification' => true]);
    $channels = Broadcast::driver()->getChannels();
    $account = Account::factory()->create();
    $unverified = User::factory()->unverified()->create();
    $verified = User::factory()->create();

    expect($channels['map']($unverified))->toBeFalse()
        ->and($channels['group-bank']($unverified))->toBeFalse()
        ->and($channels['account.{accountId}']($unverified, $account->id))->toBeFalse()
        ->and($channels['map']($verified))->toBeTrue()
        ->and($channels['account.{accountId}']($verified, $account->id))->toBeTrue();
});

it('marks unverified users as verified from the console', function () {
    $user = User::factory()->unverified()->create();

    $this->artisan('users:mark-verified')->assertSuccessful();

    expect($user->fresh()->email_verified_at)->not->toBeNull();
});
