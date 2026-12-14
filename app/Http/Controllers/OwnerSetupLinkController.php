<?php

namespace App\Http\Controllers;

use App\Services\Instance\OwnerSetupLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The one-time Owner setup link (see OwnerSetupLink). Opening it shows a
 * button and changes nothing, because mail scanners fetch links before people
 * click them. Pressing the button uses the link up and sends the Owner to the
 * password-reset form with a fresh reset token, so the link outlives the reset
 * token's own short expiry. An invalid link falls back to "forgot password".
 */
class OwnerSetupLinkController extends Controller
{
    private const INVALID = 'That setup link has expired or was already used. Request a password reset instead.';

    public function show(string $token, OwnerSetupLink $links): Response|RedirectResponse
    {
        $user = $links->find($token);

        if ($user === null) {
            return redirect()->route('password.request')->with('status', self::INVALID);
        }

        return Inertia::render('SetupPassword/Index', [
            'email' => $user->email,
            'token' => $token,
        ]);
    }

    public function store(string $token, OwnerSetupLink $links): RedirectResponse
    {
        $user = $links->consume($token);

        if ($user === null) {
            return redirect()->route('password.request')->with('status', self::INVALID);
        }

        return redirect()->route('password.reset', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->email,
        ]);
    }
}
