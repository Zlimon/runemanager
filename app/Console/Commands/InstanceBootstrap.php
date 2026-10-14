<?php

namespace App\Console\Commands;

use App\Models\Item;
use App\Models\Team;
use App\Models\User;
use App\Services\Instance\ApplyInstanceSettings;
use App\Support\Instance;
use App\Support\Roles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

#[Signature('instance:bootstrap {--owner-email= : Email of the Owner account} {--owner-name= : Display name of the Owner} {--owner-password= : Owner password (generated and printed when omitted)} {--mode=casual : clan, group or casual} {--name= : Clan or group name (ignored in casual mode)}')]
#[Description('Idempotently create the instance Owner and its initial settings. --owner-password is visible in process lists; a generated password is printed once (so it lands in container logs).')]
class InstanceBootstrap extends Command
{
    /** Item shown as the Owner's avatar when the catalogue is unavailable (coins). */
    private const FALLBACK_ICON_ID = 995;

    public function handle(ApplyInstanceSettings $apply): int
    {
        $appUrl = parse_url((string) config('app.url'));

        if (empty($appUrl['scheme']) || empty($appUrl['host'])) {
            $this->error('APP_URL must include a scheme and host (e.g. https://example.com); set it before bootstrapping.');

            return self::FAILURE;
        }

        $email = (string) $this->option('owner-email');
        $mode = (string) $this->option('mode');

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('--owner-email is required and must be a valid email address.');

            return self::FAILURE;
        }

        if (! in_array($mode, Instance::MODES, true)) {
            $this->error('--mode must be one of: '.implode(', ', Instance::MODES).'.');

            return self::FAILURE;
        }

        Roles::sync();

        $existingOwner = User::role(Roles::OWNER)->first();

        if ($existingOwner && strcasecmp($existingOwner->email, $email) !== 0) {
            $this->error("An Owner already exists ({$existingOwner->email}); refusing to create a second one for {$email}.");

            return self::FAILURE;
        }

        $password = null;

        if (! $existingOwner) {
            if (User::where('email', $email)->exists()) {
                $this->error("A user with {$email} already exists but is not the Owner; refusing to promote it.");

                return self::FAILURE;
            }

            $password = (string) ($this->option('owner-password') ?: Str::password(20, symbols: false));
            $this->createOwner($email, (string) ($this->option('owner-name') ?: 'Owner'), $password);
            $this->info("Created Owner {$email}.");
        } else {
            $this->line("Owner {$email} already exists; leaving it unchanged.");
        }

        if (Instance::isConfigured()) {
            $this->line('Instance already configured; leaving settings unchanged.');
        } else {
            $name = (string) $this->option('name');

            $apply->run([
                'instance_mode' => $mode,
                'clan_name' => $mode === Instance::MODE_CLAN ? $name : '',
                'group_name' => $mode === Instance::MODE_GROUP ? $name : '',
            ]);
            $this->info("Configured the instance in {$mode} mode.");
        }

        if ($password !== null) {
            $this->newLine();
            $this->line("Log in at /login as {$email} with password: {$password}");
            $this->line('This password is shown once; change it after first login.');
        }

        return self::SUCCESS;
    }

    private function createOwner(string $email, string $name, string $password): void
    {
        try {
            $iconId = Item::randomItemId();
        } catch (Throwable) {
            $iconId = self::FALLBACK_ICON_ID;
        }

        DB::transaction(function () use ($email, $name, $password, $iconId) {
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
        });
    }
}
