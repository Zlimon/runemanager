<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses writes while READ_ONLY is on (a cancelled subscription's grace
 * period). Reads always pass. Of the writes, only those a member still needs
 * pass: signing in and out (website and plugin), getting back in (password
 * reset, an Owner setup link, a new verification email), confirming a
 * password, deleting their own account, and the WebSocket channel handshake.
 * Plugin pushes and JSON callers get 503; a website form goes back with a
 * banner explaining why. Registration is closed outright (config/fortify.php).
 */
class EnsureNotReadOnly
{
    public const MESSAGE = 'This site is read-only. Changes are not being saved.';

    /** Writes allowed in read-only mode, by route name. */
    private const ALLOWED_ROUTES = [
        'login.store', 'logout', 'two-factor.login.store', 'password.confirm.store',
        'password.email', 'password.update', 'password.setup.store', 'verification.send',
        'current-user.destroy',
        'api.login', 'api.logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('runemanager.read_only')
            || $request->isMethodSafe()
            || $request->routeIs(...self::ALLOWED_ROUTES)
            // Echo's private-channel handshake: unnamed, and it saves nothing.
            || $request->is('broadcasting/auth')) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 503);
        }

        $request->session()->flash('flash.banner', self::MESSAGE);
        $request->session()->flash('flash.bannerStyle', 'danger');

        return back(303);
    }
}
