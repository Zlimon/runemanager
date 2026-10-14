#!/bin/sh
set -e

cd /app

# Allow one-off commands: docker run --rm <image> php artisan ...
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. Generate one with: docker run --rm <image> php artisan key:generate --show" >&2
    exit 1
fi

# Wait for PostgreSQL.
echo "Waiting for the database at ${DB_HOST}:${DB_PORT:-5432}..."
tries=0
until php -r '
    try {
        new PDO(
            "pgsql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: "5432").";dbname=".getenv("DB_DATABASE"),
            getenv("DB_USERNAME"),
            getenv("DB_PASSWORD")
        );
    } catch (Throwable $e) {
        exit(1);
    }
' >/dev/null 2>&1; do
    tries=$((tries + 1))
    if [ "$tries" -ge 60 ]; then
        echo "Database did not become reachable in time." >&2
        exit 1
    fi
    sleep 2
done

# Opt out with RUN_MIGRATIONS=false (e.g. when the control plane migrates).
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
fi

php artisan storage:link --force >/dev/null 2>&1 || true
php artisan optimize
php artisan resourcepack:ensure-vanilla
php artisan resourcepack:sync-css

exec supervisord -c /etc/supervisor/runemanager.conf
