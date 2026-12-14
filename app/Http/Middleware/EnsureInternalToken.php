<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the /internal routes the hosting control plane polls. They answer
 * only a bearer token matching INTERNAL_API_TOKEN; with no token configured
 * they do not exist (404), so a self-hosted instance exposes nothing.
 */
class EnsureInternalToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('runemanager.internal_token');

        abort_if($expected === null, 404);

        abort_unless(hash_equals((string) $expected, (string) $request->bearerToken()), 401);

        return $next($request);
    }
}
