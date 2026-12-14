<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Version
    |--------------------------------------------------------------------------
    |
    | The release this site runs, reported to the plugin by /api/plugin/meta:
    | APP_VERSION when set, else a VERSION file at the app root (written into
    | the image by `--build-arg APP_VERSION=x.y.z`, or by a deploy script),
    | else "dev". The image deliberately sets no APP_VERSION env var, which
    | would shadow a value in .env.
    |
    */

    'version' => env('APP_VERSION') ?: (is_readable(base_path('VERSION')) ? trim((string) file_get_contents(base_path('VERSION'))) : '') ?: 'dev',

    /*
    |--------------------------------------------------------------------------
    | Plugin Compatibility
    |--------------------------------------------------------------------------
    |
    | `protocol` is the range of plugin payload shapes this code accepts. It
    | is a code constant, not env: an old shape is only dropped by a release
    | that removes its handling. A plugin outside the range gets 426.
    |
    | A plugin must send both version headers; one that sends neither, or an
    | invalid one, gets 426. `min_version` refuses (426) a plugin that reports
    | a lower version and defaults to 1.0.0, the baseline. `recommended_version` only
    | makes the plugin show an "update recommended" notice. Both are
    | MAJOR.MINOR.PATCH or unset. See EnsurePluginCompatible and PluginMeta.
    |
    */

    'plugin' => [
        'protocol' => [
            'min' => 1,
            'max' => 1,
        ],
        'min_version' => env('PLUGIN_MIN_VERSION') ?: null,
        'recommended_version' => env('PLUGIN_RECOMMENDED_VERSION') ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Data Freshness
    |--------------------------------------------------------------------------
    |
    | Each data type on a player profile carries a "last updated"
    | timestamp. Once the data is older than the configured threshold (minutes),
    | the UI flags it as stale.
    |
    | Stays a config value for now; will migrate to instance Settings
    | once the admin backend lands.
    |
    */

    'freshness' => [
        'stale_after_minutes' => (int) env('FRESHNESS_STALE_AFTER_MINUTES', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Presence
    |--------------------------------------------------------------------------
    |
    | An account is "online" while its last plugin heartbeat (accounts.last_seen_at)
    | is within this window. The plugin pings roughly once a minute, so a few
    | minutes of grace covers a missed beat without showing stale presence.
    |
    */

    'presence' => [
        'online_within_minutes' => (int) env('PRESENCE_ONLINE_WITHIN_MINUTES', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Live Map
    |--------------------------------------------------------------------------
    |
    | An account appears on the Live Map while its last position push
    | (accounts.position_updated_at) is within this window. The plugin pushes
    | frequently while sharing is enabled, so a short window keeps the map
    | current and drops players quickly once they stop sharing or log out.
    |
    */

    'map' => [
        'visible_within_minutes' => (int) env('MAP_VISIBLE_WITHIN_MINUTES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Resource Packs
    |--------------------------------------------------------------------------
    |
    | How many community-hub packs a single member may install. The owner/admin
    | is exempt (instance-managed packs don't count against anyone) and the
    | bundled Vanilla is never counted. Deleting a pack frees a slot.
    |
    */

    'resource_packs' => [
        'user_install_limit' => (int) env('RESOURCE_PACK_USER_INSTALL_LIMIT', 5),

        // A directory of pack archives named `{pack}.zip` (the same zips
        // GitHub serves), checked before GitHub. Managed hosting mounts one
        // read-only cache into every tenant, so a container start never
        // depends on GitHub. A pack missing from it still comes from GitHub.
        'source' => env('RESOURCE_PACK_SOURCE') ?: null,

        // Sent with the hub's GitHub API calls. Unauthenticated calls share
        // GitHub's 60-an-hour limit per IP, which every tenant on a host uses.
        'github_token' => env('GITHUB_TOKEN') ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Managed Hosting
    |--------------------------------------------------------------------------
    |
    | `managed` marks an instance run by a hosting provider: it forces email
    | verification on and shows the provider's report link and contact in
    | every page footer (DSA notice-and-action). Self-hosters leave it off.
    |
    | `internal_token` guards /internal/stats and /internal/health, which the
    | provider's control plane polls. Unset (or shorter than 32 characters),
    | both routes 404 and the health heartbeats are not scheduled.
    |
    */

    'managed' => filter_var(env('RUNEMANAGER_MANAGED', false), FILTER_VALIDATE_BOOLEAN),

    'managed_report_url' => env('MANAGED_REPORT_URL') ?: null,

    'managed_contact_email' => env('MANAGED_CONTACT_EMAIL') ?: null,

    // A token shorter than 32 characters is treated as unset, so a weak value
    // leaves the endpoints off instead of guessable.
    'internal_token' => strlen((string) env('INTERNAL_API_TOKEN')) >= 32 ? env('INTERNAL_API_TOKEN') : null,

    /*
    |--------------------------------------------------------------------------
    | Registration and Plan Limits
    |--------------------------------------------------------------------------
    |
    | REGISTRATION=closed (or READ_ONLY) removes the register routes
    | (config/fortify.php).
    | `member_limit` caps how many users may exist; registration refuses the
    | next one with a message. Unset or 0 means no limit.
    |
    */

    // Mirrored in config/fortify.php, which drops the register routes; a
    // read-only instance takes no sign-ups either.
    'registration_open' => env('REGISTRATION', 'open') !== 'closed'
        && ! filter_var(env('READ_ONLY', false), FILTER_VALIDATE_BOOLEAN),

    'member_limit' => max(0, (int) env('MEMBER_LIMIT', 0)) ?: null,

    /*
    |--------------------------------------------------------------------------
    | Read-only Mode
    |--------------------------------------------------------------------------
    |
    | READ_ONLY=true keeps the site readable while refusing writes with 503:
    | members can still log in, download their data and delete their account,
    | but forms and plugin pushes are refused and scheduled syncs stop. Used
    | for a cancelled subscription's grace period. See EnsureNotReadOnly.
    |
    */

    'read_only' => filter_var(env('READ_ONLY', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Seeding
    |--------------------------------------------------------------------------
    |
    | `in_container` is true whenever artisan runs inside the Sail app
    | container, where `docker compose` is not reachable. The static game data
    | seeder uses it to decide between populating the catalogue itself and
    | telling the operator which host command to run. It is read here rather
    | than through env() in the seeder so it survives `config:cache`.
    |
    | `demo_mode` picks the instance mode a fresh demo seed configures
    | (clan|group|casual). An instance already carrying an `instance_mode`
    | setting keeps it; this only decides what an unconfigured one becomes.
    |
    */

    'seeding' => [
        'in_container' => env('LARAVEL_SAIL') === '1',
        'demo_mode' => env('DEMO_INSTANCE_MODE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Live Feed
    |--------------------------------------------------------------------------
    |
    | Generated by the push pipeline. Thresholds keep the feed signal-heavy —
    | the level-up filter avoids spamming every +1, the loot floor avoids
    | broadcasting trivial drops.
    |
    */

    'feed' => [

        // Notable level thresholds — emit a LEVEL_UP event only when a skill
        // *crosses* one of these (passing 70 emits one event, 71-79 stay quiet).
        'level_up_thresholds' => [50, 60, 70, 80, 85, 90, 95, 99],

        // Drops below this GP value (plugin-computed) don't make the feed.
        // Plugin pushes total_value; 0 / missing falls through the filter.
        'loot_min_value' => (int) env('FEED_LOOT_MIN_VALUE', 100_000),

        // Number of events rendered on /feed.
        'page_size' => (int) env('FEED_PAGE_SIZE', 50),

        // Client poll interval (ms). usePoll() reloads only the events prop.
        'poll_interval_ms' => (int) env('FEED_POLL_INTERVAL_MS', 15_000),

    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduler
    |--------------------------------------------------------------------------
    |
    | `items_sync` registers the weekly `items:sync` job; turn it off where the
    | item catalogue is provisioned by other means. `schedule_offset_minutes`
    | (0-59) shifts the fixed-time jobs so many instances don't call the same
    | external services in the same minute. Both are read from config only,
    | because routes/console.php must not need the database at boot.
    |
    */

    'items_sync' => filter_var(env('ITEMS_SYNC', true), FILTER_VALIDATE_BOOLEAN),

    'schedule_offset_minutes' => max(0, min(59, (int) env('SCHEDULE_OFFSET_MINUTES', 0))),

    /*
    |--------------------------------------------------------------------------
    | Email Verification
    |--------------------------------------------------------------------------
    |
    | When on, new users must verify their email before using `verified`
    | routes or logging in from the plugin. Off by default so a self-hosted
    | instance without a working mailer doesn't lock its users out; managed
    | hosting turns it on. The same env var enables Fortify's feature
    | (config/fortify.php), and User::hasVerifiedEmail() treats everyone as
    | verified while it is off.
    |
    */

    'email_verification' => filter_var(env('EMAIL_VERIFICATION', false), FILTER_VALIDATE_BOOLEAN)
        || filter_var(env('RUNEMANAGER_MANAGED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Reverb (browser-facing)
    |--------------------------------------------------------------------------
    |
    | Where browsers reach the WebSocket, which differs from the server-side
    | REVERB_* values Laravel broadcasts to (e.g. http://127.0.0.1:8080 behind a
    | proxy). Unset values default to APP_URL's host and scheme, and 443/80 by
    | scheme. In the `local` environment unset values stay null so the bundle
    | falls back to the VITE_REVERB_* build values and Sail dev keeps working.
    |
    */

    'reverb_client' => (function (): array {
        $local = env('APP_ENV') === 'local';
        $appUrl = parse_url((string) env('APP_URL', 'http://localhost'));
        $scheme = env('REVERB_CLIENT_SCHEME') ?: ($local ? null : ($appUrl['scheme'] ?? 'https'));
        $port = env('REVERB_CLIENT_PORT') ?: ($local ? null : ($appUrl['port'] ?? ($scheme === 'https' ? 443 : 80)));

        return [
            'host' => env('REVERB_CLIENT_HOST') ?: ($local ? null : ($appUrl['host'] ?? null)),
            'port' => $port === null ? null : (int) $port,
            'scheme' => $scheme,
        ];
    })(),

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated addresses/CIDRs of the reverse proxy in front of the app
    | (or '*' to trust the calling address), so client IPs, scheme and host
    | come from its X-Forwarded-* headers. Unset trusts nothing. Only trust a
    | proxy the app port is not reachable around, or the headers are forgeable.
    | Applied in AppServiceProvider (TrustProxies::at()).
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES') ?: null,

    /*
    |--------------------------------------------------------------------------
    | Sentry (browser)
    |--------------------------------------------------------------------------
    |
    | The DSN browsers report errors to, emitted into the page at runtime so
    | one built image serves any site (see Instance::sentryClientConfig()).
    | Unset sends nothing. The server side reads SENTRY_LARAVEL_DSN itself.
    |
    */

    'sentry_browser_dsn' => env('SENTRY_BROWSER_DSN') ?: null,

];
