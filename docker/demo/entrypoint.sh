#!/bin/sh
set -eu

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private bootstrap/cache

# Everything it protects is thrown away with the container, so a new key is fine.
if [ -z "${APP_KEY:-}" ]; then
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    export APP_KEY
fi

# Stops here if anything real is configured. See App\Demo\DemoGuard.
php artisan demo:prepare
php artisan optimize --except=config >/dev/null
php artisan config:cache >/dev/null

exec frankenphp run --config /etc/caddy/Caddyfile
