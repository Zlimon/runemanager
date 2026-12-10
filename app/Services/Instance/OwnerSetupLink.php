<?php

namespace App\Services\Instance;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * One-time links that let a new Owner choose their password, so a hosted
 * instance never has to email or log a plaintext one. `instance:bootstrap
 * --login-link` issues a link. Opening it only shows a button (mail scanners
 * open links before people do); pressing the button uses the link up, mints a
 * fresh password-reset token and lands on the reset form.
 *
 * Only a hash of the link's token is stored, in the cache. Each user has at
 * most one live link: issuing a new one invalidates the previous one.
 */
class OwnerSetupLink
{
    /** How long a link stays valid: long enough for a welcome email to be read late. */
    public const TTL_DAYS = 7;

    public function create(User $user): string
    {
        $token = Str::random(64);
        $hash = $this->hash($token);
        $expiresAt = now()->addDays(self::TTL_DAYS);

        Cache::put($this->userKey($user->getKey()), $hash, $expiresAt);
        Cache::put($this->tokenKey($hash), $user->getKey(), $expiresAt);

        return URL::route('password.setup', ['token' => $token]);
    }

    /**
     * The user a still-valid link was issued for, without using it up. Null
     * when the link is unknown, expired, used or replaced by a newer one.
     */
    public function find(string $token): ?User
    {
        $hash = $this->hash($token);
        $userId = Cache::get($this->tokenKey($hash));

        if ($userId === null || Cache::get($this->userKey($userId)) !== $hash) {
            return null;
        }

        return User::find($userId);
    }

    /**
     * Use the link up and return its user, or null when it is not valid. The
     * lock makes two simultaneous presses resolve to one success.
     */
    public function consume(string $token): ?User
    {
        $hash = $this->hash($token);

        return Cache::lock('owner-setup-link:consume:'.$hash, 10)->block(5, function () use ($token, $hash): ?User {
            $user = $this->find($token);

            if ($user !== null) {
                Cache::forget($this->tokenKey($hash));
                Cache::forget($this->userKey($user->getKey()));
            }

            return $user;
        });
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function tokenKey(string $hash): string
    {
        return 'owner-setup-link:'.$hash;
    }

    private function userKey(int|string $userId): string
    {
        return 'owner-setup-link:user:'.$userId;
    }
}
