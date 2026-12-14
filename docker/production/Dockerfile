# syntax=docker/dockerfile:1
# Production image. One immutable image for every site: the JS bundle is
# site-agnostic and every per-site value (APP_URL, DB, Reverb, ...) is read
# from the environment at runtime.

ARG PHP_BASE=dunglas/frankenphp:1.14.1-php8.5.13-bookworm

# --- Shared PHP base: runtime extensions + supervisor ---------------------
FROM ${PHP_BASE} AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends supervisor curl unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=ghcr.io/mlocati/php-extension-installer:2.10 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql mongodb redis pcntl gd intl zip bcmath opcache

# --- Stage 1: PHP dependencies --------------------------------------------
FROM base AS vendor

COPY --from=composer:2.9 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# --- Stage 2: front-end bundle --------------------------------------------
FROM node:22.21-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci

COPY . .
# resources/js/app.js imports Ziggy from vendor/
COPY --from=vendor /app/vendor/tightenco/ziggy ./vendor/tightenco/ziggy
# Optional: upload source maps to Sentry (they never ship in the image). The token is a build secret,
# so it stays out of the layers:
#   docker build --secret id=sentry_auth_token,env=SENTRY_AUTH_TOKEN \
#     --build-arg SENTRY_ORG=... --build-arg SENTRY_PROJECT=... ...
ARG SENTRY_ORG
ARG SENTRY_PROJECT
RUN --mount=type=secret,id=sentry_auth_token,env=SENTRY_AUTH_TOKEN npm run build

# --- Final runtime image --------------------------------------------------
FROM base AS runtime

ENV APP_ENV=production \
    APP_DEBUG=false \
    SERVER_NAME=:8000 \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    XDG_DATA_HOME=/tmp/caddy-data

WORKDIR /app

COPY --from=vendor --chown=www-data:www-data /app /app
COPY --from=assets --chown=www-data:www-data /app/public/build /app/public/build
COPY docker/production/supervisord.conf /etc/supervisor/runemanager.conf
COPY docker/production/Caddyfile /etc/caddy/Caddyfile
COPY docker/production/entrypoint.sh /usr/local/bin/entrypoint
COPY docker/production/php.ini /usr/local/etc/php/conf.d/zz-runemanager.ini

RUN chmod +x /usr/local/bin/entrypoint \
    && mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache public/resource-packs \
        /tmp/caddy-config /tmp/caddy-data \
    && chown -R www-data:www-data storage bootstrap/cache public /tmp/caddy-config /tmp/caddy-data
RUN setcap -r /usr/local/bin/frankenphp 2>/dev/null || true

# The release this image runs, reported to the plugin by /api/plugin/meta:
#   docker build --build-arg APP_VERSION=1.2.0 ...
# Written to a file rather than ENV so APP_VERSION in .env still overrides it.
ARG APP_VERSION
RUN if [ -n "$APP_VERSION" ]; then printf '%s\n' "$APP_VERSION" > /app/VERSION; fi

# Persist across container replacement (see compose.prod.yml).
VOLUME ["/app/storage", "/app/public/resource-packs"]

USER www-data
EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=90s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint"]
