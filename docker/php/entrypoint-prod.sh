#!/bin/sh
# Production entrypoint for the app image (php-fpm, reverb, queue, scheduler).
# Caches config/routes/events in the container's own bootstrap/cache. Because config is
# cached here, changes to .env take effect after `docker compose ... up -d` recreates containers.
set -e

# Without a readable .env Laravel would silently fall back to its defaults (e.g. SQLite).
if [ ! -r /var/www/html/.env ]; then
    echo "FATAL: /var/www/html/.env is missing or not readable by $(id -un) (uid $(id -u))." >&2
    echo "       Mount the production .env (deploy.sh sets it to root:33, mode 640)." >&2
    exit 1
fi

php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan event:cache --quiet

# Compiled views live in the shared storage volume: only the web PHP process builds them.
if [ "$1" = "php-fpm" ]; then
    php artisan view:cache --quiet
fi

exec "$@"
