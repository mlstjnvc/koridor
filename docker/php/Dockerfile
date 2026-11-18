# syntax=docker/dockerfile:1
# Single image used by app (php-fpm), reverb, queue and scheduler.
#   target "dev"  → bind-mounted source, includes Node for Vite + Wayfinder
#   target "prod" → source, vendor and built assets baked in

ARG PHP_VERSION=8.4
ARG NODE_VERSION=24

FROM node:${NODE_VERSION}-bookworm-slim AS node

# ---------------------------------------------------------------- base
FROM php:${PHP_VERSION}-fpm-bookworm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev libonig-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip pcntl opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

# ---------------------------------------------------------------- dev
FROM base AS dev

# Node is needed in the PHP image because the Wayfinder Vite plugin shells out to `php artisan`.
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# pcov: fast code coverage for `php artisan test --coverage` (dev only).
RUN pecl install pcov && docker-php-ext-enable pcov

COPY docker/php/php-dev.ini /usr/local/etc/php/conf.d/zz-dev.ini

# ---------------------------------------------------------------- assets (prod build stage)
FROM dev AS assets

# Public values baked into the JS bundle. The Reverb host/port are NOT baked:
# in production the browser connects to the page's own origin (Caddy proxies /app).
ARG VITE_APP_NAME="Trio Fantasticus"
ARG VITE_REVERB_APP_KEY=""
ENV VITE_APP_NAME=${VITE_APP_NAME} \
    VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY} \
    VITE_REVERB_HOST=""

COPY . .
# package:discover registers Wayfinder, whose Vite plugin runs `php artisan wayfinder:generate`.
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts \
    && php artisan package:discover \
    && npm ci \
    && npm run build \
    && rm -rf node_modules

# ---------------------------------------------------------------- prod (php-fpm, reverb, queue, scheduler)
FROM base AS prod

COPY docker/php/php-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY docker/php/entrypoint-prod.sh /usr/local/bin/app-entrypoint
COPY --chown=www-data:www-data . .
COPY --from=assets --chown=www-data:www-data /var/www/html/public/build ./public/build
COPY --from=assets --chown=www-data:www-data /var/www/html/vendor ./vendor

RUN composer dump-autoload --optimize --no-dev \
    && rm -rf node_modules tests .git \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /usr/local/bin/app-entrypoint

USER www-data
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

# ---------------------------------------------------------------- web (Caddy: TLS, static files, PHP, websockets)
FROM caddy:2.10-alpine AS web
COPY docker/caddy/Caddyfile /etc/caddy/Caddyfile
COPY --from=assets /var/www/html/public /srv/public
