#!/usr/bin/env bash
# Bring up a working local environment from a clean checkout.
#
#   ./infra/scripts/bootstrap-dev.sh
#
# Idempotent: safe to re-run. Does nothing destructive - it never drops a
# database or deletes a volume.
#
# Local development is MariaDB and Redis in Docker plus a PHP 8.4 toolbox
# image; the API, the queue and the two frontends run from the checkout. There
# is no local copy of production, because production is a shared hosting
# account (CLAUDE.md section 2, decision of 2026-12-03).
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

COMPOSE=(docker compose --env-file .env -f infra/compose.yaml)
PHP=("${COMPOSE[@]}" run --rm -T php)

if [[ ! -f .env ]]; then
  cp .env.example .env
  echo "Created .env from .env.example."
fi

if [[ ! -f apps/api/.env ]]; then
  cp apps/api/.env.example apps/api/.env
  echo "Created apps/api/.env from its example."
fi

echo "==> Building the php toolbox image"
"${COMPOSE[@]}" build php

echo "==> Starting MariaDB and Redis"
"${COMPOSE[@]}" up -d --wait mariadb redis

echo "==> Installing PHP dependencies"
"${PHP[@]}" composer install --no-interaction --no-progress

# The API refuses to boot without an APP_KEY. key:generate writes it into
# apps/api/.env, which is the file artisan actually reads.
if ! grep -qE '^APP_KEY=base64:.+' apps/api/.env; then
  echo "==> Generating APP_KEY"
  "${PHP[@]}" php artisan key:generate --force
fi

echo "==> Running migrations"
"${PHP[@]}" php artisan migrate --force

echo "==> Seeding demo data"
# Non-production only, and only demo data (CLAUDE.md section 7).
"${PHP[@]}" php artisan db:seed --force

echo "==> Installing JavaScript dependencies"
pnpm install --frozen-lockfile

cat <<'NEXT'

Ready. From here:

  pnpm dev                      the two Next.js apps
  pnpm api:serve                the API on http://127.0.0.1:8000
  pnpm api:check                Pint, PHPStan and Pest

The queue and the scheduler are cron jobs in production and are not running
here. Drive them by hand when you need to - this publishes the outbox first,
which is what puts a domain event on the queue in the first place:

  pnpm api:drain

NEXT
