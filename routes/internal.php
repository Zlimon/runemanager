<?php

use App\Http\Controllers\Internal;
use App\Http\Middleware\EnsureInternalToken;
use Illuminate\Support\Facades\Route;

/*
 * Endpoints for the hosting control plane. Registered outside the web and api
 * groups (bootstrap/app.php): no session, no setup gate, no plugin middleware.
 * They 404 unless INTERNAL_API_TOKEN is set, and need it as a bearer token.
 * Deliberately unthrottled: the limiter's store is the database, and the
 * health check must still answer (503 with details) while Postgres is down.
 * The token is 32+ characters and the container's Caddy refuses /internal
 * from the public proxy, so there is nothing to brute-force.
 */
Route::middleware(EnsureInternalToken::class)->prefix('internal')->group(function () {
    Route::get('/stats', [Internal\StatsController::class, 'show'])->name('internal.stats');
    Route::get('/health', [Internal\HealthController::class, 'show'])->name('internal.health');
});
