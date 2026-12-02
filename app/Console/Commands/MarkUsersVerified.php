<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Users who register while EMAIL_VERIFICATION is off are never verified, so
 * run this right before turning the flag on, or they lose `verified` pages and
 * plugin login until they verify.
 */
#[Signature('users:mark-verified')]
#[Description('Mark every user without a verified email as verified (run before enabling EMAIL_VERIFICATION).')]
class MarkUsersVerified extends Command
{
    public function handle(): int
    {
        $updated = User::query()
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);

        $this->info(sprintf('Marked %d users as verified.', $updated));

        return self::SUCCESS;
    }
}
