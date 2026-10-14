<?php

namespace App\Http\Controllers;

use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;

/**
 * Fortify's forgot-password controller with the `password-reset` limiter
 * (FortifyServiceProvider) in front of `store`. Fortify registers the route
 * with no throttle of its own, and each request sends mail through the
 * instance's provider. Bound in place of Fortify's controller, so the route
 * name and URL stay Fortify's.
 */
class ThrottledPasswordResetLinkController extends PasswordResetLinkController
{
    public function __construct()
    {
        $this->middleware('throttle:password-reset')->only('store');
    }
}
