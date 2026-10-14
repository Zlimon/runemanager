<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

const PROXY_IP = '172.18.0.2';

/** Apply runemanager.trusted_proxies the way the app does at boot. */
function trustProxies(?string $proxies): void
{
    TrustProxies::flushState();
    config(['runemanager.trusted_proxies' => $proxies]);
    (new AppServiceProvider(app()))->boot();
}

beforeEach(function () {
    Route::get('/_test/client-ip', fn (Request $request) => $request->ip());
});

afterEach(fn () => TrustProxies::flushState());

it('reads the client IP from X-Forwarded-For when the proxy is trusted', function () {
    trustProxies(PROXY_IP);

    $this->withServerVariables(['REMOTE_ADDR' => PROXY_IP])
        ->get('/_test/client-ip', ['X-Forwarded-For' => '203.0.113.7'])
        ->assertSee('203.0.113.7');
});

it('ignores X-Forwarded-For when no proxy is trusted', function () {
    trustProxies(null);

    $this->withServerVariables(['REMOTE_ADDR' => PROXY_IP])
        ->get('/_test/client-ip', ['X-Forwarded-For' => '203.0.113.7'])
        ->assertSee(PROXY_IP);
});

it('keys the password-reset limiter per client behind a trusted proxy', function () {
    trustProxies('*');
    Notification::fake();
    $this->withServerVariables(['REMOTE_ADDR' => PROXY_IP]);

    foreach (range(1, 5) as $attempt) {
        $this->post('/forgot-password', ['email' => "a{$attempt}@example.com"], ['X-Forwarded-For' => '203.0.113.7'])
            ->assertStatus(302);
    }

    $this->post('/forgot-password', ['email' => 'a6@example.com'], ['X-Forwarded-For' => '203.0.113.7'])
        ->assertStatus(429);
    $this->post('/forgot-password', ['email' => 'b@example.com'], ['X-Forwarded-For' => '198.51.100.9'])
        ->assertStatus(302);
});
