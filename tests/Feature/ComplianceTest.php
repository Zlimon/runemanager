<?php

use App\Events\AccountMoved;
use App\Events\AccountStatusUpdated;
use App\Events\AccountVitalsUpdated;
use App\Helpers\SettingHelper;
use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Models\User;
use App\Services\Instance\InstanceStats;
use App\Support\Instance;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
});

it('fills the instance name and operator email into the privacy policy and terms', function () {
    SettingHelper::setSetting('instance_mode', Instance::MODE_CLAN);
    SettingHelper::setSetting('clan_name', 'Knights of Falador');
    SettingHelper::setSetting('operator_email', 'ops@example.com');
    SettingHelper::setSetting('instance_configured', true, 'bool');

    $this->get(route('policy.show'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('PrivacyPolicy')
            ->where('policy', fn ($html) => str_contains($html, 'Knights of Falador')
                && str_contains($html, 'ops@example.com')
                && ! str_contains($html, '{{')));

    $this->get(route('terms.show'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('terms', fn ($html) => str_contains($html, 'ops@example.com')));
});

it('shows the legal pages before setup is finished', function () {
    $this->get(route('policy.show'))->assertOk()->assertInertia(fn ($page) => $page->component('PrivacyPolicy'));
});

it('saves the operator contact email from general settings', function () {
    $this->actingAs(adminUser())
        ->put(route('admin.settings.update'), [
            'instance_mode' => Instance::MODE_CASUAL,
            'operator_email' => 'ops@example.com',
        ])
        ->assertRedirect();

    expect(Instance::operatorEmail())->toBe('ops@example.com');

    $this->actingAs(adminUser())
        ->put(route('admin.settings.update'), ['instance_mode' => Instance::MODE_CASUAL, 'operator_email' => 'nope'])
        ->assertSessionHasErrors('operator_email');
});

it('rejects registration without the age confirmation', function () {
    $this->post('/register', [
        'name' => 'Young User',
        'email' => 'young@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => true,
        'icon_id' => 4151,
    ])->assertSessionHasErrors('age_confirmed');

    $this->assertGuest();
    expect(User::where('email', 'young@example.com')->exists())->toBeFalse();
});

describe('hidden presence', function () {
    beforeEach(function () {
        $this->owner = User::factory()->withPersonalTeam()->create();
        $this->viewer = User::factory()->withPersonalTeam()->create();
        $this->account = Account::factory()->for($this->owner)->create([
            'username' => 'Shy',
            'last_seen_at' => now(),
            'activity' => 'Fishing',
            'world_x' => 3200,
            'world_y' => 3200,
            'world_plane' => 0,
            'position_updated_at' => now(),
        ]);
    });

    it('shows the account on the map and online until the owner hides it', function () {
        $this->actingAs($this->viewer)->get(route('map.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 1));

        $this->actingAs($this->owner)->put(route('privacy.presence'), ['hide_presence' => true])->assertRedirect();
        expect($this->owner->fresh()->hide_presence)->toBeTrue();
    });

    it('hides the account from other members but not from its owner', function () {
        $this->owner->forceFill(['hide_presence' => true])->save();

        $this->actingAs($this->viewer)->get(route('map.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 0));
        $this->actingAs($this->owner)->get(route('map.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 1));

        $account = $this->account->fresh()->load('user');
        expect($account->livePositionFor($this->viewer))->toBeNull()
            ->and($account->livePositionFor($this->owner))->not->toBeNull();

        $asViewer = request()->setUserResolver(fn () => $this->viewer);
        $shown = (new AccountResource($account))->toArray($asViewer);
        expect($shown['online'])->toBeFalse()->and($shown['activity'])->toBeNull();

        $asOwner = request()->setUserResolver(fn () => $this->owner);
        $own = (new AccountResource($account))->toArray($asOwner);
        expect($own['online'])->toBeTrue()->and($own['activity'])->toBe('Fishing');
    });
});

it('never turns an instance name into a markdown link', function () {
    SettingHelper::setSetting('instance_mode', Instance::MODE_CLAN);
    SettingHelper::setSetting('clan_name', '[x](javascript:alert(1))');
    SettingHelper::setSetting('instance_configured', true, 'bool');

    $this->get(route('policy.show'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('policy', fn ($html) => ! str_contains($html, 'href="javascript:')
                && str_contains($html, '[x](javascript:alert(1))')));
});

describe('hidden presence enforcement', function () {
    beforeEach(function () {
        $this->owner = User::factory()->withPersonalTeam()->create(['hide_presence' => true]);
        $this->viewer = User::factory()->withPersonalTeam()->create();
        $this->account = Account::factory()->for($this->owner)->create([
            'username' => 'Shy',
            'account_hash' => 'hash-shy',
            'last_seen_at' => now(),
            'world_x' => 3200,
            'world_y' => 3200,
            'world_plane' => 0,
            'position_updated_at' => now(),
        ]);
    });

    it('sends presence broadcasts to the owner only', function () {
        $channels = fn (object $event): array => array_map(fn ($c) => $c->name, $event->broadcastOn());

        expect($channels(new AccountMoved($this->account)))->toBe(['private-App.Models.User.'.$this->owner->id])
            ->and($channels(new AccountStatusUpdated($this->account)))
            ->toBe(['private-account.'.$this->account->id, 'private-App.Models.User.'.$this->owner->id]);

        $this->owner->forceFill(['hide_presence' => false])->save();

        expect($channels(new AccountMoved($this->account->fresh())))->toBe(['private-map']);
    });

    it('keeps plugin pushes on the owner channels, not the map', function () {
        Event::fake([AccountMoved::class, AccountStatusUpdated::class, AccountVitalsUpdated::class]);
        Sanctum::actingAs($this->owner);
        $headers = ['Accept' => 'application/json', 'X-Account-Hash' => 'hash-shy', 'X-Account-Username' => 'Shy'];

        $this->putJson('/api/plugin/position', ['x' => 1, 'y' => 2, 'plane' => 0], $headers)->assertSuccessful();
        $this->putJson('/api/plugin/status', ['activity' => 'Fishing'], $headers)->assertSuccessful();

        Event::assertDispatched(AccountMoved::class, fn ($event) => ! in_array('private-map', array_map(fn ($c) => $c->name, $event->broadcastOn())));
        Event::assertDispatched(AccountStatusUpdated::class, fn ($event) => ! in_array('private-map', array_map(fn ($c) => $c->name, $event->broadcastOn())));
    });

    it('only lets the owner join the account channel', function () {
        $channel = collect(Broadcast::getChannels())->get('account.{accountId}');

        expect($channel($this->viewer, $this->account->id))->toBeFalse()
            ->and($channel($this->owner, $this->account->id))->toBeTrue();
    });

    it('returns no position for ?focus= to others but does to the owner', function () {
        $this->actingAs($this->viewer)->get(route('map.index', ['focus' => 'Shy']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('focus', null));
        $this->actingAs($this->owner)->get(route('map.index', ['focus' => 'Shy']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('focus.x', 3200));
    });

    it('leaves hidden members out of the online count', function () {
        expect((new InstanceStats)->counts()['online'])->toBe(0);

        $this->owner->forceFill(['hide_presence' => false])->save();

        expect((new InstanceStats)->counts()['online'])->toBe(1);
    });

    it('validates the presence toggle as a boolean', function () {
        $this->actingAs($this->owner)->put(route('privacy.presence'), ['hide_presence' => 'maybe'])
            ->assertSessionHasErrors('hide_presence');
        $this->actingAs($this->owner)->put(route('privacy.presence'), ['hide_presence' => false])->assertRedirect();

        expect($this->owner->fresh()->hide_presence)->toBeFalse();
    });
});
