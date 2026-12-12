# The local toolbox image (infra/compose.yaml, service "php").
#
# It is NOT a deployment artefact. Production is the shared hosting account's
# own PHP 8.4 under LiteSpeed (CLAUDE.md section 2, decision of 2026-12-03);
# nothing here is built, pushed or deployed. The point is only that artisan,
# Pest, Pint and PHPStan run against the same PHP version and the same
# extension set as the host, from a machine that may have neither.
#
# Extensions match what the panel reports enabled for the account: pdo_mysql
# for MariaDB, bcmath because composer.json requires it for exact money
# arithmetic, redis for cache, session and queue, intl and zip for Laravel.
FROM php:8.4-cli

# The -dev packages stay installed on purpose. Purging them with
# --auto-remove also takes the runtime libraries the compiled extensions link
# against (libicu, libzip), and intl and zip then fail to load at startup. A
# smaller image would be worth that dance for something we shipped; this one
# never leaves a developer's machine.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        libicu-dev libzip-dev unzip git; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip; \
    pecl install redis; \
    docker-php-ext-enable redis; \
    rm -rf /var/lib/apt/lists/*

# Composer, taken from the official image rather than curl-piped into a shell.
COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

# PHPStan and a full Pest run both need more than the 128M default.
RUN printf 'memory_limit=2G\n' > /usr/local/etc/php/conf.d/zz-memory.ini

WORKDIR /app
