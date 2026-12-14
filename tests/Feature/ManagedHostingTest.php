<?php

use App\Http\Middleware\EnsureNotReadOnly;
use App\Jobs\RecordQueueHeartbeat;
use App\Models\Account;
use App\Models\ResourcePack;
use App\Models\User;
use App\Services\Instance\RuntimeHealth;
use App\Services\ResourcePacks\InstallResourcePack;
use App\Services\ResourcePacks\ResourcePackHub;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Jetstream\Jetstream;
use Laravel\Sanctum\Sanctum;

function registrationPayload(string $email): array
{
    return [
        'name' => 'New Member',
        'email' => $email,
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature(),
        'age_confirmed' => true,
        'icon_id' => 4151, // Abyssal whip, from the shared item catalogue
    ];
}

/** A RuntimeHealth whose Reverb probe answers $reverbOk instead of opening a socket. */
function healthWithReverb(bool $reverbOk): void
{
    test()->partialMock(RuntimeHealth::class, function ($mock) use ($reverbOk) {
        $mock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('reverb')
            ->andReturn($reverbOk ? ['ok' => true] : ['ok' => false, 'detail' => 'down']);
    });
}

describe('internal endpoints', function () {
    it('does not exist while no internal token is configured', function () {
        config(['runemanager.internal_token' => null]);

        $this->getJson('/internal/stats')->assertNotFound();
        $this->getJson('/internal/health')->assertNotFound();
    });

    it('refuses a missing or wrong token', function () {
        config(['runemanager.internal_token' => 'right-token']);

        $this->getJson('/internal/stats')->assertUnauthorized();
        $this->withToken('wrong-token')->getJson('/internal/health')->assertUnauthorized();
    });

    it('reports plan usage and versions to the control plane', function () {
        config([
            'runemanager.internal_token' => 'right-token',
            'runemanager.version' => '1.0.0',
            'runemanager.member_limit' => 50,
        ]);
        $this->freezeTime();
        $user = User::factory()->create();
        Account::factory()->create(['user_id' => $user->id, 'last_seen_at' => now()->subMinutes(5)]);
        User::factory()->create(['suspended_at' => now()]);

        $this->withToken('right-token')->getJson('/internal/stats')
            ->assertOk()
            ->assertJson([
                'version' => '1.0.0',
                'mode' => 'casual',
                'configured' => true,
                'read_only' => false,
                'member_limit' => 50,
                'users' => 2,
                'suspended_users' => 1,
                'accounts' => 1,
                'members' => 1,
                'last_plugin_activity_at' => now()->subMinutes(5)->toIso8601String(),
                'failed_jobs' => 0,
            ]);
    });

    it('is healthy when the databases, heartbeats and Reverb all answer', function () {
        config(['runemanager.internal_token' => 'right-token']);
        healthWithReverb(true);
        Cache::forever(RuntimeHealth::SCHEDULER_KEY, now()->timestamp);
        (new RecordQueueHeartbeat)->handle();

        $this->withToken('right-token')->getJson('/internal/health')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonPath('checks.mongodb.ok', true)
            ->assertJsonPath('checks.queue.ok', true);
    });

    it('is unhealthy when the queue heartbeat is stale', function () {
        config(['runemanager.internal_token' => 'right-token']);
        healthWithReverb(true);
        $this->freezeTime();
        Cache::forever(RuntimeHealth::SCHEDULER_KEY, now()->timestamp);
        Cache::forever(RuntimeHealth::QUEUE_KEY, now()->subSeconds(RuntimeHealth::HEARTBEAT_MAX_AGE_SECONDS + 1)->timestamp);

        $this->withToken('right-token')->getJson('/internal/health')
            ->assertServiceUnavailable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('checks.queue.ok', false)
            ->assertJsonPath('checks.scheduler.ok', true);
    });

    it('is unhealthy when Reverb is down', function () {
        config(['runemanager.internal_token' => 'right-token']);
        healthWithReverb(false);
        Cache::forever(RuntimeHealth::SCHEDULER_KEY, now()->timestamp);
        Cache::forever(RuntimeHealth::QUEUE_KEY, now()->timestamp);

        $this->withToken('right-token')->getJson('/internal/health')
            ->assertServiceUnavailable()
            ->assertJsonPath('checks.reverb.ok', false);
    });
});

describe('member limit', function () {
    beforeEach(function () {
        if (! Features::enabled(Features::registration())) {
            $this->markTestSkipped('Registration support is not enabled.');
        }
    });

    it('refuses a sign-up once the site holds as many users as its limit', function () {
        config(['runemanager.member_limit' => 1]);
        User::factory()->create();

        $this->post('/register', registrationPayload('late@example.com'))
            ->assertSessionHasErrors(['email' => 'This site has reached its member limit. Ask the site owner to make room.']);

        $this->assertGuest();
        expect(User::where('email', 'late@example.com')->exists())->toBeFalse();
    });

    it('accepts a sign-up below the limit', function () {
        config(['runemanager.member_limit' => 2]);
        User::factory()->create();

        $this->post('/register', registrationPayload('second@example.com'))->assertSessionHasNoErrors();

        $this->assertAuthenticated();
    });
});

describe('read-only mode', function () {
    it('sends a website form back with a banner and saves nothing', function () {
        config(['runemanager.read_only' => true]);
        $user = User::factory()->create(['dark_mode' => false]);

        $this->actingAs($user)->from('/feed')->put(route('dark-mode.update'), ['dark_mode' => true])
            ->assertRedirect('/feed')
            ->assertSessionHas('flash.banner', EnsureNotReadOnly::MESSAGE)
            ->assertSessionHas('flash.bannerStyle', 'danger');

        expect($user->fresh()->dark_mode)->toBeFalse();
    });

    it('refuses plugin pushes with 503', function () {
        config(['runemanager.read_only' => true]);
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/plugin/inventory', ['items' => []], [
            'X-Account-Hash' => '123456789',
            'X-Account-Username' => 'Zezima',
            'X-Account-Type' => 'normal',
        ])->assertServiceUnavailable()->assertJsonPath('message', EnsureNotReadOnly::MESSAGE);
    });

    it('still lets a member who forgot their password ask for a reset', function () {
        config(['runemanager.read_only' => true]);
        Notification::fake();
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionMissing('flash.banner');

        Notification::assertSentTo($user, ResetPassword::class);
    });

    it('still lets members sign in and browse', function () {
        config(['runemanager.read_only' => true]);
        $user = User::factory()->create(['password' => 'correct-horse']);

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse']);

        $this->assertAuthenticatedAs($user);
        $this->get(route('feed.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('read_only', true));
    });
});

it('shares the hosting provider footer links only on a managed instance', function () {
    config([
        'runemanager.managed' => true,
        'runemanager.managed_report_url' => 'https://host.example/report',
        'runemanager.managed_contact_email' => 'abuse@host.example',
    ]);

    $this->get(route('feed.index'))->assertInertia(fn (Assert $page) => $page
        ->where('hosting.report_url', 'https://host.example/report')
        ->where('hosting.contact_email', 'abuse@host.example'));

    config(['runemanager.managed' => false]);

    $this->get(route('feed.index'))->assertInertia(fn (Assert $page) => $page->where('hosting', null));
});

describe('resource pack source', function () {
    it('installs a pack from the local source without downloading it', function () {
        $source = sys_get_temp_dir().'/rm-pack-source-'.Str::random(6);
        File::ensureDirectoryExists($source);
        $zip = new ZipArchive;
        $zip->open("{$source}/pack-source-test.zip", ZipArchive::CREATE);
        $zip->addFromString('resource-packs-pack-source-test/marker.txt', 'from the cache');
        $zip->close();
        config(['runemanager.resource_packs.source' => $source]);
        Http::preventStrayRequests();
        Http::fake(['raw.githubusercontent.com/melkypie/resource-packs/pack-source-test/pack.properties' => Http::response('', 404)]);

        try {
            app(InstallResourcePack::class)->install('pack-source-test');

            expect(File::get(public_path('resource-packs/pack-source-test/marker.txt')))->toBe('from the cache')
                ->and(ResourcePack::where('name', 'pack-source-test')->exists())->toBeTrue();
        } finally {
            File::deleteDirectory(public_path('resource-packs/pack-source-test'));
            File::deleteDirectory($source);
        }
    });

    it('never takes an archive from outside the source directory', function () {
        $root = sys_get_temp_dir().'/rm-pack-source-'.Str::random(6);
        File::ensureDirectoryExists("{$root}/packs");
        $zip = new ZipArchive;
        $zip->open("{$root}/escape.zip", ZipArchive::CREATE);
        $zip->addFromString('escape/marker.txt', 'outside');
        $zip->close();
        config(['runemanager.resource_packs.source' => "{$root}/packs"]);
        Http::preventStrayRequests();
        Http::fake(['github.com/*' => Http::response('', 404)]);

        try {
            expect(fn () => app(InstallResourcePack::class)->install('../escape'))
                ->toThrow(RuntimeException::class, 'HTTP 404');
        } finally {
            File::deleteDirectory($root);
        }
    });

    it('sends the GitHub token with the hub listing', function () {
        config(['runemanager.resource_packs.github_token' => 'gh-secret']);
        Cache::flush();
        $history = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], json_encode([['name' => 'pack-one']]))]));
        $stack->push(Middleware::history($history));

        expect((new ResourcePackHub(new Client(['handler' => $stack])))->branches())->toBe(['pack-one'])
            ->and($history[0]['request']->getHeaderLine('Authorization'))->toBe('Bearer gh-secret');
    });
});
