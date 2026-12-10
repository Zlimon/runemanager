<?php

namespace App\Console\Commands;

use App\Models\Item;
use App\Models\Team;
use App\Models\User;
use App\Services\Instance\ApplyInstanceSettings;
use App\Services\Instance\OwnerSetupLink;
use App\Support\Instance;
use App\Support\Roles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

#[Signature('instance:bootstrap {--owner-email= : Email of the Owner account} {--owner-name= : Display name of the Owner} {--owner-password= : Owner password (generated and printed when omitted)} {--mode=casual : clan, group or casual} {--name= : Clan or group name (ignored in casual mode)} {--login-link : Issue a one-time link for the Owner to choose a password instead of printing one} {--json : Print the result as one JSON object (for the hosting control plane)}')]
#[Description('Idempotently create the instance Owner and its initial settings. --owner-password is visible in process lists; a generated password is printed once (so it lands in container logs) unless --login-link issues a one-time setup link instead.')]
class InstanceBootstrap extends Command
{
    /** Item shown as the Owner's avatar when the catalogue is unavailable (coins). */
    private const FALLBACK_ICON_ID = 995;

    public function handle(ApplyInstanceSettings $apply, OwnerSetupLink $links): int
    {
        $appUrl = parse_url((string) config('app.url'));

        if (empty($appUrl['scheme']) || empty($appUrl['host'])) {
            return $this->failWith('APP_URL must include a scheme and host (e.g. https://example.com); set it before bootstrapping.');
        }

        $email = (string) $this->option('owner-email');
        $mode = (string) $this->option('mode');

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->failWith('--owner-email is required and must be a valid email address.');
        }

        if (! in_array($mode, Instance::MODES, true)) {
            return $this->failWith('--mode must be one of: '.implode(', ', Instance::MODES).'.');
        }

        Roles::sync();

        $existingOwner = User::role(Roles::OWNER)->first();

        if ($existingOwner && strcasecmp($existingOwner->email, $email) !== 0) {
            return $this->failWith("An Owner already exists ({$existingOwner->email}); refusing to create a second one for {$email}.");
        }

        $password = null;
        $loginLink = (bool) $this->option('login-link');
        $configuredNow = false;
        $ownerCreated = false;

        if (! $existingOwner) {
            if (User::where('email', $email)->exists()) {
                return $this->failWith("A user with {$email} already exists but is not the Owner; refusing to promote it.");
            }

            $password = (string) ($this->option('owner-password') ?: Str::password(20, symbols: false));
            $existingOwner = $this->createOwner($email, (string) ($this->option('owner-name') ?: 'Owner'), $password);
            $ownerCreated = true;
            $this->report("Created Owner {$email}.", highlight: true);

            // With a setup link the generated password is never shown; the
            // Owner chooses their own through the link.
            if ($loginLink && ! $this->option('owner-password')) {
                $password = null;
            }
        } else {
            $this->report("Owner {$email} already exists; leaving it unchanged.");
        }

        if (Instance::isConfigured()) {
            $this->report('Instance already configured; leaving settings unchanged.');
        } else {
            $name = (string) $this->option('name');

            $apply->run([
                'instance_mode' => $mode,
                'clan_name' => $mode === Instance::MODE_CLAN ? $name : '',
                'group_name' => $mode === Instance::MODE_GROUP ? $name : '',
            ]);
            $configuredNow = true;
            $this->report("Configured the instance in {$mode} mode.", highlight: true);
        }

        // Issued on every run that asks, so the control plane can resend one.
        $setupUrl = $loginLink ? $links->create($existingOwner) : null;

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'owner_email' => $existingOwner->email,
                'owner_created' => $ownerCreated,
                'configured_now' => $configuredNow,
                'mode' => Instance::mode(),
                'setup_url' => $setupUrl,
                'setup_url_expires_in_days' => $setupUrl ? OwnerSetupLink::TTL_DAYS : null,
                'password' => $password,
            ], JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if ($setupUrl !== null) {
            $this->newLine();
            $this->line("One-time link for {$email} to choose a password: {$setupUrl}");
            $this->line('It works once and expires in '.OwnerSetupLink::TTL_DAYS.' days.');
        }

        if ($password !== null) {
            $this->newLine();
            $this->line("Log in at /login as {$email} with password: {$password}");
            $this->line('This password is shown once; change it after first login.');
        }

        return self::SUCCESS;
    }

    /**
     * Report an error and exit non-zero; under --json the error is the one
     * JSON object on stdout, so the control plane can parse every outcome.
     */
    private function failWith(string $message): int
    {
        $this->option('json')
            ? $this->line((string) json_encode(['error' => $message], JSON_UNESCAPED_SLASHES))
            : $this->error($message);

        return self::FAILURE;
    }

    /**
     * Progress output, silenced under --json so stdout stays one JSON object.
     */
    private function report(string $message, bool $highlight = false): void
    {
        if ($this->option('json')) {
            return;
        }

        $highlight ? $this->info($message) : $this->line($message);
    }

    private function createOwner(string $email, string $name, string $password): User
    {
        try {
            $iconId = Item::randomItemId();
        } catch (Throwable) {
            $iconId = self::FALLBACK_ICON_ID;
        }

        return DB::transaction(function () use ($email, $name, $password, $iconId) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'icon_id' => $iconId,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $user->ownedTeams()->save(Team::forceCreate([
                'user_id' => $user->id,
                'name' => explode(' ', $name, 2)[0]."'s Team",
                'personal_team' => true,
            ]));

            $user->assignRole(Roles::OWNER);

            return $user;
        });
    }
}
