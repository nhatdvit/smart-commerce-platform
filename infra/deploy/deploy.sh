#!/usr/bin/env bash
# Cut a release on the shared hosting account and switch to it.
#
#   infra/deploy/deploy.sh <ssh-host> [--ref main|<tag>|<sha>] [--with-migrations]
#
# The deployed environment is the account's own PHP under LiteSpeed, not a
# container (CLAUDE.md section 2, decision of 2026-12-03). This builds a
# release directory next to the live one and moves a symlink, so the window in
# which the site is half-updated is the length of one `ln -sfn`.
#
# Migrations are NOT part of a release by default: section 9 wants them as an
# explicit, reviewed step. Pass --with-migrations once you have read what
# `migrate --pretend` prints.
set -euo pipefail

usage() {
    sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'
    exit "${1:-1}"
}

HOST=""
REF="main"
WITH_MIGRATIONS=0
KEEP_RELEASES=5

while [ $# -gt 0 ]; do
    case "$1" in
        --ref) REF="${2:?--ref needs a branch or tag}"; shift 2 ;;
        --with-migrations) WITH_MIGRATIONS=1; shift ;;
        --keep) KEEP_RELEASES="${2:?--keep needs a number}"; shift 2 ;;
        -h|--help) usage 0 ;;
        -*) echo "unknown option: $1" >&2; usage ;;
        *) HOST="$1"; shift ;;
    esac
done

[ -n "$HOST" ] || usage

REPO_URL="$(git config --get remote.origin.url)"
[ -n "$REPO_URL" ] || { echo "no origin remote to deploy from" >&2; exit 1; }

# UTC, sortable, and the same string the symlink will point at.
RELEASE="$(date -u +%Y%m%dT%H%M%SZ)"

echo "==> deploying ${REF} to ${HOST} as release ${RELEASE}"

# The whole remote side runs as one shell, so a failure anywhere leaves the
# previous release live and the symlink untouched.
ssh "$HOST" REPO_URL="$REPO_URL" REF="$REF" RELEASE="$RELEASE" \
    WITH_MIGRATIONS="$WITH_MIGRATIONS" KEEP_RELEASES="$KEEP_RELEASES" \
    PHP_BIN="${PHP_BIN:-}" 'bash -seu' <<'REMOTE'
ROOT="$HOME/apps/smart-commerce"
SHARED="$ROOT/shared"
TARGET="$ROOT/releases/$RELEASE"

# The account's own `php` is 8.1 (CloudLinux alt-php), while composer.json
# requires ^8.4 — so resolve the binary rather than trusting PATH. Without
# this, `composer install` fails a platform check and `artisan` never starts.
PHP="${PHP_BIN:-}"
[ -n "$PHP" ] || for candidate in /opt/alt/php85/usr/bin/php /opt/alt/php84/usr/bin/php; do
    [ -x "$candidate" ] && PHP="$candidate" && break
done
[ -n "$PHP" ] || PHP="$(command -v php || true)"
[ -n "$PHP" ] || { echo "no php binary found" >&2; exit 1; }

PHP_VERSION="$("$PHP" -r 'echo PHP_MAJOR_VERSION * 100 + PHP_MINOR_VERSION;')"
[ "$PHP_VERSION" -ge 804 ] || {
    echo "need PHP 8.4+, but $PHP is $("$PHP" -r 'echo PHP_VERSION;')" >&2
    echo "set the account's PHP version in the panel, or pass PHP_BIN=/opt/alt/phpXX/usr/bin/php" >&2
    exit 1
}

# Extensions, checked here rather than left to fail mid-release. The panel
# enables these per PHP version under "Bo chon PHP" > "Tien ich mo rong PHP",
# and the set enabled for one version is not the set for another.
#
# redis is required only when the application is configured to talk to Redis
# through the phpredis extension. predis/predis is pure PHP and needs nothing
# enabled, so an account that cannot turn the extension on sets
# REDIS_CLIENT=predis and this check steps aside instead of blocking a release
# it has no business blocking.
REQUIRED_EXTENSIONS="bcmath pdo_mysql"
REDIS_CLIENT="$(grep -E '^REDIS_CLIENT=' "$SHARED/.env" 2>/dev/null | tail -1 | cut -d= -f2- | tr -d "\"' ")"
[ "${REDIS_CLIENT:-phpredis}" = "predis" ] || REQUIRED_EXTENSIONS="$REQUIRED_EXTENSIONS redis"

for ext in $REQUIRED_EXTENSIONS; do
    "$PHP" -m | grep -qx "$ext" || {
        echo "PHP extension '$ext' is not enabled for $("$PHP" -r 'echo PHP_VERSION;')" >&2
        if [ "$ext" = redis ]; then
            echo "enable it in the panel, or set REDIS_CLIENT=predis in $SHARED/.env" >&2
        fi
        exit 1
    }
done

COMPOSER_BIN="$(command -v composer || echo /usr/local/bin/composer)"
[ -f "$COMPOSER_BIN" ] || { echo "composer not found at $COMPOSER_BIN" >&2; exit 1; }

[ -f "$SHARED/.env" ] || { echo "missing $SHARED/.env - see infra/deploy/README.md" >&2; exit 1; }

mkdir -p "$ROOT/releases" "$SHARED/storage" "$HOME/logs"

echo "--> fetching $REF"
# `--branch` takes a branch or a tag and refuses a commit, but an automated
# deploy names the exact commit that passed CI rather than whatever main points
# at by the time the release is approved - another merge can land in between.
# A 40-character SHA is therefore fetched directly; GitHub serves an arbitrary
# commit to a fetch that asks for it by name.
if printf '%s' "$REF" | grep -Eq '^[0-9a-f]{40}$'; then
    git init -q "$TARGET"
    git -C "$TARGET" remote add origin "$REPO_URL"
    git -C "$TARGET" fetch -q --depth 1 origin "$REF"
    git -C "$TARGET" checkout -q --detach FETCH_HEAD
else
    git clone --depth 1 --branch "$REF" "$REPO_URL" "$TARGET"
fi

cd "$TARGET/apps/api"

echo "--> linking shared state"
# .env and storage belong to the account, not to a release: a release that
# carried its own would lose every upload and log on the next deploy.
ln -sfn "$SHARED/.env" "$TARGET/apps/api/.env"
rm -rf "$TARGET/apps/api/storage"
ln -sfn "$SHARED/storage" "$TARGET/apps/api/storage"

echo "--> composer install"
"$PHP" "$COMPOSER_BIN" install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader

echo "--> checking configuration before anything goes live"
"$PHP" artisan app:validate-config

if [ "$WITH_MIGRATIONS" = "1" ]; then
    echo "--> migrating"
    "$PHP" artisan migrate --force
else
    echo "--> skipping migrations (pass --with-migrations to run them)"
fi

echo "--> caching config, routes and views"
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

echo "--> switching current -> $RELEASE"
ln -sfn "$TARGET" "$ROOT/current"

echo "--> telling the next cron worker to pick up the new code"
# queue:work re-reads the code each minute anyway; this stops a worker that is
# mid-run from finishing the minute on the old release.
"$PHP" artisan queue:restart

echo "--> pruning old releases, keeping $KEEP_RELEASES"
cd "$ROOT/releases"
ls -1dt ./*/ 2>/dev/null | tail -n "+$((KEEP_RELEASES + 1))" | xargs -r rm -rf

echo "done: $RELEASE is live"
REMOTE

echo "==> ${RELEASE} is live on ${HOST}"
