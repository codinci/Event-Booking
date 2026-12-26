# syntax=docker/dockerfile:1
# The public demo as one container: web server, PHP and invented data in SQLite.
# It needs no other service, no volume and no secret.
FROM dunglas/frankenphp:1-php8.4 AS php
RUN install-php-extensions pdo_sqlite gd intl zip opcache

# Vite asks Laravel for the route helpers, so the build needs both PHP and Node.
FROM php AS build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize \
    && VITE_APP_NAME=Gather npm run build \
    && rm -rf node_modules tests bootstrap/cache/*.php storage

FROM php AS runtime
ENV APP_NAME=Gather APP_ENV=demo APP_DEBUG=false DEMO_MODE=true \
    LOG_CHANNEL=json LOG_LEVEL=warning SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync MAIL_MAILER=array \
    SERVER_NAME=:8080 XDG_DATA_HOME=/tmp/caddy XDG_CONFIG_HOME=/tmp/caddy
COPY docker/demo/php.ini /usr/local/etc/php/conf.d/gather.ini
COPY docker/demo/Caddyfile /etc/caddy/Caddyfile
COPY --chmod=755 docker/demo/entrypoint.sh /usr/local/bin/gather-demo
COPY --from=build /app /app
# Runs as a normal user on high ports, so the server needs no special rights.
RUN setcap -r /usr/local/bin/frankenphp && useradd --uid 10001 --no-create-home gather \
    && mkdir -p storage && chown -R gather storage bootstrap/cache
WORKDIR /app
USER gather
EXPOSE 8080 8443
HEALTHCHECK --interval=15s --timeout=5s --start-period=40s CMD curl -fsS http://127.0.0.1:8081/ready || exit 1
ENTRYPOINT ["gather-demo"]

# For tests/load only.
FROM runtime AS load
USER root
RUN install-php-extensions pdo_mysql
USER gather

# Last, so it is what gets built by default. It has no MySQL or Redis driver, so
# even a wrong setting could not connect it to a real database.
FROM runtime AS demo
