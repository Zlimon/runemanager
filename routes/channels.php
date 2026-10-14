<?php

use App\Models\Account;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// The live channels require a verified email when EMAIL_VERIFICATION is on,
// matching the `verified` pages they feed (User::hasVerifiedEmail()).

// Live Map — any authenticated user may watch every account's position.
Broadcast::channel('map', fn ($user) => $user !== null && $user->hasVerifiedEmail());

// Account Show — any authenticated user may watch an account's live data updates
// (profiles are viewable by any logged-in user).
// While the owner hides their presence, only the owner may listen.
Broadcast::channel('account.{accountId}', function ($user, $accountId) {
    if ($user === null || ! $user->hasVerifiedEmail()) {
        return false;
    }

    $account = Account::query()->with('user')->find($accountId);

    return $account === null || ! $account->hidesPresenceFrom($user);
});

// Group Bank — any authenticated user may watch the shared bank for changes
// (the page itself is auth-gated and GROUP-only).
Broadcast::channel('group-bank', fn ($user) => $user !== null && $user->hasVerifiedEmail());
