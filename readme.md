# RuneManager

RuneManager is a self-hostable website for Old School RuneScape players, clans and Group Ironman teams. A RuneLite plugin pushes in-game data to your instance, and the site turns it into profiles, hiscores, a live activity feed, a live map, loot logs, a calendar, news posts and announcements.

An instance runs in exactly one mode, chosen in Settings -> General (switching mode wipes all account data):

- **CLAN**: members claim accounts from the clan roster.
- **GROUP**: a Group Ironman team, including the shared group bank.
- **CASUAL**: any player can connect their own account.

Data flows one way: the RuneLite plugin (separate repository, "RuneManager" on the Plugin Hub) logs in to your website and pushes snapshots and events. The site itself only pulls the official OSRS hiscores and the collection log (TempleOSRS). Feed events reach browsers in real time over Laravel Reverb.

## Requirements

- A Linux host with Docker and Docker Compose v2 (about 1 GB RAM free for the four containers).
- A domain name and a TLS reverse proxy (Caddy, nginx, Traefik, a cloud load balancer). The app container speaks plain HTTP only.
- An SMTP account for password resets and email verification (recommended).

## Quick start (production, Docker)

The stack in `compose.prod.yml` runs the app (web server, queue worker, scheduler and Reverb in one container), PostgreSQL, two MongoDB instances (player snapshots, and the read-only game data catalogue) and a one-shot job that seeds the catalogue.

1. Clone and configure:

   ```sh
   git clone https://github.com/zlimon/runemanager.git
   cd runemanager
   cp .env.production.example .env
   ```

2. Build the image, then generate the application key and paste it into `APP_KEY`. Keep it forever; changing it logs everyone out and breaks encrypted data.

   ```sh
   docker compose -f compose.prod.yml build app
   docker run --rm runemanager:local php artisan key:generate --show
   ```

3. Edit `.env` and set at least:
   - `APP_URL` (public URL with scheme, no trailing slash), `APP_KEY`
   - `DB_PASSWORD`, `MONGODB_PASSWORD`, `MONGODB_STATIC_PASSWORD` (letters and digits only; they are placed into connection URIs)
   - `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` (random strings, e.g. `openssl rand -hex 16`)
   - `MAIL_*` and `MAIL_FROM_ADDRESS`

4. Start the stack. The first start seeds the game data catalogue (the `gamedata-seed` service) before the app starts, and the app runs database migrations on boot.

   ```sh
   docker compose -f compose.prod.yml up -d
   ```

5. Create the Owner account and initial settings (the password is generated and printed once if you omit `--owner-password`):

   ```sh
   docker compose -f compose.prod.yml exec app php artisan instance:bootstrap \
       --owner-email=you@example.com --mode=clan --name="My Clan"
   ```

   `--mode` is `clan`, `group` or `casual` (default `casual`); `--name` is ignored in casual mode. The command is idempotent. Add `--login-link` to get a one-time link (valid 7 days) for the Owner to choose a password instead, and `--json` for machine-readable output.

6. Put a TLS reverse proxy in front. Forward everything to the app's port (`APP_HTTP_PORT`, default 8000), including the WebSocket path `/app`, which the container routes to Reverb itself so the browser uses the same host as the site. The port is bound to `127.0.0.1` by default (`APP_BIND`), so the proxy must run on the same host; if it runs elsewhere set `APP_BIND=0.0.0.0`, firewall the port to the proxy and narrow `TRUSTED_PROXIES` to its address. Set `SESSION_SECURE_COOKIE=true` (already in the example) since you serve over HTTPS. Example Caddyfile:

   ```
   runemanager.example.com {
       reverse_proxy 127.0.0.1:8000
   }
   ```

   Caddy proxies WebSocket upgrades automatically. With nginx, add `proxy_set_header Upgrade $http_upgrade;`, `proxy_set_header Connection "upgrade";` and `proxy_http_version 1.1;`, and send `X-Forwarded-Proto`/`Host` headers.

7. Log in at `/login`, then finish setup in Settings -> General (mode, names, operator contact email, default resource pack, hiscore refresh cadence).

A pre-built image can be used instead of building: set `RUNEMANAGER_IMAGE` in `.env` to `ghcr.io/zlimon/runemanager:<version>` (for example `1.2.0`), or `:latest` for the newest release. An optional Redis service is available with `--profile redis` (then set `QUEUE_CONNECTION`/`CACHE_STORE=redis` and `REDIS_HOST=redis`); the default uses the database for queue, cache and sessions.

## Connecting the RuneLite plugin

1. In RuneLite's Plugin Hub, install **RuneManager**.
2. Open the plugin settings. Under **Connection**, set **Base URL** (config key `baseUrl`) to your site, e.g. `https://runemanager.example.com` (no trailing slash).
3. Under **Credentials**, enter your RuneManager email and password. They are used once to obtain an API token; you can clear the password afterwards.
4. Choose what to sync under **Data sync**; everything except screenshots, theme sync and location sharing is on by default.

Plugin source and a list of the data it sends: https://github.com/zlimon/runemanager-plugin

## Plugin compatibility

One plugin build talks to many sites on different versions, and players update the plugin late, so compatibility has to hold both ways.

- The plugin sends `X-RuneManager-Plugin` (its version, `x.y.z`) and `X-RuneManager-Protocol` (an integer, bumped only for breaking payload changes) on every request. 1.0.0 is the baseline: a request without both headers, or with an invalid one, is refused like an outdated plugin.
- `GET /api/plugin/meta` (no login, cached 5 minutes) tells the plugin this site's version (`APP_VERSION`), the protocol range it accepts, `min_plugin_version`, `recommended_plugin_version`, the instance mode and which data it accepts (`features`). The plugin skips anything the site does not list.
- Every other `/api/*` route answers **426 Upgrade Required** when a version header is missing or invalid, when the protocol is outside the accepted range, or when the plugin's version is below `PLUGIN_MIN_VERSION` (default `1.0.0`). The `Upgrade-Required-Reason` header says whether the plugin (`plugin_outdated`) or the site (`server_outdated`) is behind.
- Settings → Plugin traffic breaks the logged requests down by plugin version, so you can see who still runs an old one.

Release order for a change to what the plugin sends:

1. The site ships an additive change (new optional fields or a new endpoint).
2. Managed sites are upgraded.
3. The plugin release is published.
4. Plugin Hub approves it.
5. Wait at least 2 plugin releases **and** 30 days.
6. Only then remove the old shape (raise the protocol minimum in code, or `PLUGIN_MIN_VERSION`).

## Configuration reference

Set in `.env` (see `.env.production.example` for the full list). Instance-wide behaviour such as mode, names and the hiscore refresh cadence is configured in the admin UI (Settings), not in `.env`.

| Variable | Default | Purpose |
|---|---|---|
| `APP_URL` | | Public URL; Reverb browser settings default from it |
| `RUN_MIGRATIONS` | `true` | Run `migrate --force` on container start |
| `EMAIL_VERIFICATION` | `false` | Require verified email to use the site and plugin. Set `true` once `MAIL_*` works; run `php artisan users:mark-verified` first if people already registered |
| `ITEMS_SYNC` | `true` | Register the weekly `items:sync` job; set `false` to skip it |
| `SCHEDULE_OFFSET_MINUTES` | `0` | Shift fixed-time scheduled jobs by 0-59 minutes |
| `REVERB_CLIENT_HOST` / `_PORT` / `_SCHEME` | from `APP_URL` | Where browsers reach the WebSocket |
| `REVERB_ALLOWED_ORIGINS` | `APP_URL` host | Comma-separated hosts (wildcards allowed) allowed to open a socket; add `www.` or alias hosts here if people reach the site on them |
| `APP_VERSION` | the image's version, else `dev` | Release reported to the plugin. An image built with `--build-arg APP_VERSION=x.y.z` reports that; a non-Docker deploy sets it here or writes a `VERSION` file at the app root (e.g. `git describe --tags > VERSION`) |
| `PLUGIN_MIN_VERSION` | unset | Refuse (426) plugins that report a lower version; see [Plugin compatibility](#plugin-compatibility) |
| `PLUGIN_RECOMMENDED_VERSION` | unset | Plugins below it show players an "update recommended" notice; never enforced |
| `REGISTRATION` | `open` | `closed` removes sign-up |
| `MEMBER_LIMIT` | unset | Maximum number of users; sign-up refuses the next one |
| `READ_ONLY` | `false` | Keep the site browsable but refuse changes and plugin pushes (503) and stop scheduled syncs |
| `RESOURCE_PACK_SOURCE` | unset | Directory of `{pack}.zip` archives checked before GitHub |
| `GITHUB_TOKEN` | unset | Token for the resource-pack hub's GitHub API calls (otherwise 60 an hour per IP) |
| `RUNEMANAGER_MANAGED` | `false` | Hosting providers: forces email verification and shows `MANAGED_REPORT_URL` / `MANAGED_CONTACT_EMAIL` in every footer |
| `INTERNAL_API_TOKEN` | unset | Enables `GET /internal/stats` and `/internal/health` with this bearer token; block `/internal` at your proxy too |
| `SENTRY_LARAVEL_DSN` / `SENTRY_BROWSER_DSN` | unset | Sentry DSNs for server and browser errors; empty sends nothing |
| `TRUSTED_PROXIES` | `*` in compose | Proxies whose `X-Forwarded-*` headers are trusted; safe with the loopback bind |
| `SESSION_SECURE_COOKIE` | `true` in the example | Send session cookies over HTTPS only |
| `WOM_API_URL` | `https://api.wiseoldman.net/v2` | Wise Old Man API |
| `WOM_API_KEY` | empty | Optional; raises the rate limit |
| `WOM_USER_AGENT` | derived from `APP_URL` | User agent sent to Wise Old Man |
| `APP_HTTP_PORT` | `8000` | Host port the app container listens on |
| `APP_BIND` | `127.0.0.1` | Host interface that port is bound to |
| `RUNEMANAGER_IMAGE` | `runemanager:local` | Image to run |

## Releases

Pushing a tag `vX.Y.Z` publishes `ghcr.io/zlimon/runemanager:X.Y.Z` and moves `latest` to it, with `APP_VERSION` set to `X.Y.Z` (`.github/workflows/publish-image.yml`). A released version is never published again: fix forward with a new tag. Each push to `master` publishes `sha-<commit>` for testing; `latest` only ever points at a release.

## Updating

1. Back up first (see below).
2. Pull the new code (`git pull`) or set `RUNEMANAGER_IMAGE` to the new tag.
3. `docker compose -f compose.prod.yml up -d --build`

Migrations, route/config caching and resource-pack CSS refresh run automatically when the app container starts.

## Backups

Back up PostgreSQL, the player MongoDB, and the two app volumes. The game data catalogue (`mongodb-static`) can be re-seeded and needs no backup. Keep `.env`, especially `APP_KEY`.

```sh
docker compose -f compose.prod.yml exec -T pgsql sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' > runemanager.sql
docker compose -f compose.prod.yml exec -T mongodb sh -c 'mongodump -u "$MONGO_INITDB_ROOT_USERNAME" -p "$MONGO_INITDB_ROOT_PASSWORD" --authenticationDatabase admin --archive' > mongodb.archive
```

Volumes `app-storage` (uploads such as avatars and screenshots) and `resource-packs` (installed packs; re-downloadable) are named Docker volumes, prefixed with the Compose project name; copy them with any volume backup method.

## Development

Development uses Laravel Sail (`docker-compose.yml`):

```sh
./vendor/bin/sail up -d
./vendor/bin/sail artisan test --compact
./vendor/bin/sail npm run dev
```

Feature tests run on in-memory SQLite and a separate MongoDB test database.

## Privacy and legal notes

- If you run a public instance, you are the data controller for the personal data of your users (emails, OSRS account data, IP addresses). Review the privacy policy and terms of service templates (`resources/markdown/policy.md` and `terms.md`) and adapt them to your jurisdiction, and set the **Operator contact email** in Settings -> General so users know whom to contact.
- RuneManager is a fan project and is not endorsed by or affiliated with Jagex, RuneLite or Wise Old Man. Jagex Fan Content Policy notice, as used in the bundled terms:

  > The site is a fan project. Created using intellectual property belonging to Jagex Limited under the terms of Jagex's Fan Content Policy. This content is not endorsed by or affiliated with Jagex. "Old School RuneScape" and "RuneScape" are trademarks of Jagex Limited.

  If you deploy publicly, check the current Fan Content Policy yourself, in particular its restrictions on monetisation.

## License

AGPL-3.0-only, see `LICENSE`. If you run a modified version as a network service, you must offer its complete source code, including your changes, to the users of that service.
