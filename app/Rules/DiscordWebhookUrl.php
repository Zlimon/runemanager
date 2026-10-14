<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * An https Discord webhook URL (`/api/webhooks/{id}/{token}` on discord.com,
 * discordapp.com or their ptb./canary. subdomains). The webhook is POSTed from
 * the queue, so anything else would let an admin aim the server at internal
 * hosts (SSRF). `DeliverWebhook` checks `passes()` again at send time.
 */
class DiscordWebhookUrl implements ValidationRule
{
    private const HOSTS = [
        'discord.com', 'ptb.discord.com', 'canary.discord.com',
        'discordapp.com', 'ptb.discordapp.com', 'canary.discordapp.com',
    ];

    public static function passes(mixed $value): bool
    {
        if (! is_string($value) || $value !== trim($value)) {
            return false;
        }

        $parts = parse_url($value);

        if ($parts === false
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! in_array(strtolower($parts['host'] ?? ''), self::HOSTS, true)) {
            return false;
        }

        return preg_match('#^/api(/v\d+)?/webhooks/\d+/[A-Za-z0-9_-]+/?\z#', $parts['path'] ?? '') === 1;
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::passes($value)) {
            $fail('The webhook must be a Discord webhook URL (https://discord.com/api/webhooks/…).');
        }
    }
}
