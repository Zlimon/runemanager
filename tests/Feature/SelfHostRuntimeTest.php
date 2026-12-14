<?php

use App\Helpers\SettingHelper;
use App\Models\User;
use App\Services\Instance\OwnerSetupLink;
use App\Support\Instance;
use App\Support\Roles;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => SettingHelper::setSetting('instance_configured', false, 'bool'));

function scheduledEvents(): array
{
    // Re-evaluate routes/console.php against the current config.
    $schedule = new Schedule;
    ScheduleFacade::swap($schedule);
    require base_path('routes/console.php');

    return $schedule->events();
}

function expressionFor(string $command): ?string
{
    return collect(scheduledEvents())
        ->first(fn ($event) => str_contains((string) $event->command, $command))
        ?->expression;
}

it('bootstraps the owner and initial settings', function () {
    $this->artisan('instance:bootstrap', [
        '--owner-email' => 'owner@example.com',
        '--owner-name' => 'Boss',
        '--owner-password' => 'secret-pass-123',
        '--mode' => 'clan',
        '--name' => 'The Clan',
    ])->assertSuccessful();

    $owner = User::where('email', 'owner@example.com')->firstOrFail();

    expect($owner->hasRole(Roles::OWNER))->toBeTrue()
        ->and($owner->email_verified_at)->not->toBeNull()
        ->and(Instance::mode())->toBe('clan')
        ->and(Instance::name())->toBe('The Clan')
        ->and(Instance::isConfigured())->toBeTrue();
});

it('generates and prints a password when none is given', function () {
    $this->artisan('instance:bootstrap', ['--owner-email' => 'owner@example.com'])
        ->expectsOutputToContain('with password:')
        ->assertSuccessful();
});

it('is idempotent for the same owner', function () {
    $args = ['--owner-email' => 'owner@example.com', '--mode' => 'casual'];

    $this->artisan('instance:bootstrap', $args)->assertSuccessful();
    $this->artisan('instance:bootstrap', $args)->assertSuccessful();

    expect(User::count())->toBe(1);
});

it('refuses a second owner with a different email', function () {
    $this->artisan('instance:bootstrap', ['--owner-email' => 'owner@example.com'])->assertSuccessful();

    $this->artisan('instance:bootstrap', ['--owner-email' => 'other@example.com'])->assertFailed();

    expect(User::where('email', 'other@example.com')->exists())->toBeFalse();
});

it('does not schedule items:sync when ITEMS_SYNC is off', function () {
    config(['runemanager.items_sync' => false]);

    expect(expressionFor('items:sync'))->toBeNull();
});

it('schedules items:sync weekly by default', function () {
    expect(expressionFor('items:sync'))->toBe('0 0 * * 0');
});

it('shifts the fixed-time jobs by the schedule offset', function () {
    config(['runemanager.schedule_offset_minutes' => 17]);

    expect(expressionFor('wom:sync'))->toBe('17 5 * * *')
        ->and(expressionFor('plugin-traffic:prune'))->toBe('47 4 * * *')
        ->and(expressionFor('collection-log:sync'))->toBe('17 0 * * *')
        ->and(expressionFor('items:sync'))->toBe('17 0 * * 0');
});

it('emits the reverb client config without the secret', function () {
    config([
        'broadcasting.connections.reverb.key' => 'pub-key',
        'broadcasting.connections.reverb.secret' => 'super-secret-value',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'runemanager.reverb_client' => ['host' => 'ws.example.com', 'port' => 443, 'scheme' => 'https'],
    ]);

    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)->toContain('window.__reverb')
        ->toContain('pub-key')
        ->toContain('ws.example.com')
        ->not->toContain('127.0.0.1')
        ->not->toContain('super-secret-value');
});

it('emits no sentry config without a browser dsn', function () {
    config(['runemanager.sentry_browser_dsn' => null]);

    expect(Instance::sentryClientConfig())->toBeNull();
    expect($this->get('/login')->assertOk()->getContent())->toContain('window.__sentry = null');
});

it('emits the sentry config with the site tag and release', function () {
    config([
        'app.url' => 'https://clan.example.com',
        'runemanager.sentry_browser_dsn' => 'https://pub@o1.ingest.sentry.io/2',
        'sentry.release' => '1.2.3',
    ]);

    expect(Instance::sentryClientConfig())->toMatchArray([
        'dsn' => 'https://pub@o1.ingest.sentry.io/2',
        'release' => '1.2.3',
        'initialScope' => ['tags' => ['site' => 'clan.example.com']],
    ]);
    expect($this->get('/login')->assertOk()->getContent())->toContain('window.__sentry')
        ->toContain('clan.example.com');
});

it('refuses to bootstrap when APP_URL has no scheme or host', function () {
    config(['app.url' => 'example.com']);

    $this->artisan('instance:bootstrap', ['--owner-email' => 'owner@example.com'])->assertFailed();

    expect(User::count())->toBe(0);
});

it('prints a one-time setup link as JSON instead of a password', function () {
    $exitCode = Artisan::call('instance:bootstrap', ['--owner-email' => 'owner@example.com', '--login-link' => true, '--json' => true]);

    expect($exitCode)->toBe(0);
    $result = json_decode(trim(Artisan::output()), true);

    expect($result)->toMatchArray([
        'owner_email' => 'owner@example.com',
        'owner_created' => true,
        'configured_now' => true,
        'password' => null,
        'setup_url_expires_in_days' => 7,
    ])->and($result['setup_url'])->toStartWith(url('/setup-password/'));
});

it('shows the setup page without using the link up', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com']);
    $url = app(OwnerSetupLink::class)->create($owner);

    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SetupPassword/Index')
        ->where('email', 'owner@example.com'));

    // A mail scanner's prefetch must leave the link working for the person.
    $this->get($url)->assertOk();
});

it('sends the owner to the reset form once, then to forgot-password', function () {
    $owner = User::factory()->create(['email' => 'owner@example.com']);
    $url = app(OwnerSetupLink::class)->create($owner);

    $response = $this->post($url);

    $response->assertRedirectContains('/reset-password/');
    expect($response->headers->get('Location'))->toContain('email=owner%40example.com');

    $this->post($url)
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status', 'That setup link has expired or was already used. Request a password reset instead.');
    $this->get($url)->assertRedirect(route('password.request'));
});

it('invalidates an older setup link when a new one is issued', function () {
    $owner = User::factory()->create();
    $older = app(OwnerSetupLink::class)->create($owner);
    $newer = app(OwnerSetupLink::class)->create($owner);

    $this->post($older)->assertRedirect(route('password.request'));
    $this->post($newer)->assertRedirectContains('/reset-password/');
});

it('expires a setup link after seven days', function () {
    $url = app(OwnerSetupLink::class)->create(User::factory()->create());

    $this->travel(OwnerSetupLink::TTL_DAYS)->days();
    $this->travel(1)->minute();

    $this->post($url)->assertRedirect(route('password.request'));
});

it('reports bootstrap errors as JSON under --json', function () {
    $exitCode = Artisan::call('instance:bootstrap', ['--owner-email' => 'not-an-email', '--json' => true]);

    expect($exitCode)->toBe(1)
        ->and(json_decode(trim(Artisan::output()), true))
        ->toBe(['error' => '--owner-email is required and must be a valid email address.']);
});

it('keeps the health heartbeats and local housekeeping but drops every sync while read-only', function () {
    config(['runemanager.read_only' => true, 'runemanager.internal_token' => str_repeat('t', 40)]);

    $descriptions = collect(scheduledEvents())->map(fn ($event) => $event->description ?? $event->command);

    expect($descriptions)->toContain('health:scheduler-heartbeat', 'health:queue-heartbeat')
        ->and(expressionFor('plugin-traffic:prune'))->toBe('30 4 * * *')
        ->and(expressionFor('hiscores:sync'))->toBeNull()
        ->and(expressionFor('wom:sync'))->toBeNull();
});

it('schedules the health heartbeats every minute only when the control plane can read them', function () {
    $heartbeats = fn () => collect(scheduledEvents())
        ->filter(fn ($event) => str_starts_with((string) $event->description, 'health:'));

    config(['runemanager.internal_token' => null]);
    expect($heartbeats())->toBeEmpty();

    config(['runemanager.internal_token' => str_repeat('t', 40)]);
    expect($heartbeats())->toHaveCount(2)
        ->and($heartbeats()->pluck('expression')->unique()->values()->all())->toBe(['* * * * *']);
});
