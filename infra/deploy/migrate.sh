#!/usr/bin/env bash
# Run the API's migrations against the hosting account's MariaDB.
#
#   infra/deploy/migrate.sh <ssh-host> [--pretend | --run]
#
# Deliberately not part of deploy.sh: CLAUDE.md section 9 wants migrations as
# an explicit, reviewed step, so a release never carries them and a deploy can
# never surprise the database. --pretend (the default) prints the SQL and
# touches nothing; --run applies it.
#
# A rollback re-points the `current` symlink and does NOT undo a migration,
# which is why every migration has to stay compatible with the release before
# it - the same requirement section 9 already states.
set -euo pipefail

usage() {
    sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'
    exit "${1:-1}"
}

HOST=""
MODE="pretend"

while [ $# -gt 0 ]; do
    case "$1" in
        --pretend) MODE="pretend"; shift ;;
        --run) MODE="run"; shift ;;
        -h|--help) usage 0 ;;
        -*) echo "unknown option: $1" >&2; usage ;;
        *) HOST="$1"; shift ;;
    esac
done

[ -n "$HOST" ] || usage

echo "==> migrations on ${HOST} (${MODE})"

ssh "$HOST" MODE="$MODE" PHP_BIN="${PHP_BIN:-}" 'bash -seu' <<'REMOTE'
# The account's `php` on the command line is 8.1 while the application needs
# 8.4+, so resolve the binary rather than trusting PATH. deploy.sh does the
# same thing for the same reason (infra/deploy/README.md).
PHP="${PHP_BIN:-}"
[ -n "$PHP" ] || for candidate in /opt/alt/php85/usr/bin/php /opt/alt/php84/usr/bin/php; do
    [ -x "$candidate" ] && PHP="$candidate" && break
done
[ -n "$PHP" ] || PHP="$(command -v php || true)"
[ -n "$PHP" ] || { echo "no php binary found" >&2; exit 1; }

CURRENT="$HOME/apps/smart-commerce/current/apps/api"
[ -d "$CURRENT" ] || { echo "no release is live at $CURRENT" >&2; exit 1; }
cd "$CURRENT"

echo "--> release $(readlink "$HOME/apps/smart-commerce/current")"

if [ "$MODE" = pretend ]; then
    "$PHP" artisan migrate --pretend
else
    "$PHP" artisan migrate --force
fi
REMOTE

if [ "$MODE" = pretend ]; then
    echo "==> nothing was applied; re-run with --run to apply it"
else
    echo "==> migrations applied on ${HOST}"
fi
