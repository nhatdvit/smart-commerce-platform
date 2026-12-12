#!/usr/bin/env bash
# Logical backup of the MariaDB database.
#
#   ./infra/scripts/db-backup.sh --host <ssh-host> [output-dir]   production
#   ./infra/scripts/db-backup.sh --local          [output-dir]    local docker
#
# The backup that matters is the production one, and it has to land off the
# host: the shared hosting account is one disk with no snapshots, so a dump
# that only ever exists there is not a backup
# (docs/database/DATABASE_SPEC.md section 9). Test a restore on a schedule; an
# untested backup is not a backup either.
set -euo pipefail

MODE=""
HOST=""
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

while [ $# -gt 0 ]; do
    case "$1" in
        --host) MODE="remote"; HOST="${2:?--host needs an ssh host}"; shift 2 ;;
        --local) MODE="local"; shift ;;
        -*) echo "unknown option: $1" >&2; exit 1 ;;
        *) OUT_DIR="$1"; shift ;;
    esac
done

[ -n "$MODE" ] || { echo "pass --host <ssh-host> or --local" >&2; exit 1; }

OUT_DIR="${OUT_DIR:-infra/backups}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -p "$OUT_DIR"

# --single-transaction takes the dump from one consistent InnoDB snapshot
# without locking the tables, so an order can still be placed while it runs.
# --routines and --triggers because the schema has generated columns and CHECK
# constraints that a bare table dump would not carry back.
#
# An array locally, so the shell splits it on arguments rather than on
# whitespace; the same flags cross to the remote side as one string in the
# environment, where that shell splits them itself.
DUMP_FLAGS=(--single-transaction --quick --routines --triggers --default-character-set=utf8mb4)

if [ "$MODE" = "remote" ]; then
    TARGET="${OUT_DIR}/production-${STAMP}.sql.gz"
    echo "==> Dumping ${HOST} to ${TARGET}"
    # The credentials stay on the host, read from the deployed .env, so no
    # password is ever typed here or lands in this machine's shell history.
    # The heredoc is quoted: every expansion below belongs to the remote
    # shell, and DUMP_FLAGS reaches it through the environment instead of
    # being spliced in from here.
    ssh "$HOST" DUMP_FLAGS="${DUMP_FLAGS[*]}" 'bash -seu' <<'REMOTE' | gzip > "$TARGET"
set -a; . "$HOME/apps/smart-commerce/shared/.env"; set +a
# shellcheck disable=SC2086  # DUMP_FLAGS is a flag list and must split
mariadb-dump $DUMP_FLAGS \
  --host="$DB_HOST" --port="${DB_PORT:-3306}" \
  --user="$DB_USERNAME" --password="$DB_PASSWORD" "$DB_DATABASE"
REMOTE
    echo "==> Done: $(du -h "$TARGET" | cut -f1)"
    echo "Restore into a scratch database first, never straight over production:"
    echo "  gunzip -c $TARGET | mariadb -u <user> -p <scratch-database>"
else
    # .env is written per machine and is not in the repo, so there is nothing
    # for shellcheck to follow. The directive has to sit directly above the
    # source itself, which is why this is not the one-line form it was: on a
    # compound line the directive attaches to the first command, not to the
    # dot.
    set -a
    if [ -f .env ]; then
        # shellcheck source=/dev/null
        . ./.env
    fi
    set +a
    : "${DB_DATABASE:?DB_DATABASE is required}"
    : "${DB_USERNAME:?DB_USERNAME is required}"

    TARGET="${OUT_DIR}/${DB_DATABASE}-${STAMP}.sql.gz"
    echo "==> Dumping local ${DB_DATABASE} to ${TARGET}"
    docker compose --env-file .env -f infra/compose.yaml exec -T mariadb \
        mariadb-dump "${DUMP_FLAGS[@]}" \
        --user="$DB_USERNAME" --password="$DB_PASSWORD" "$DB_DATABASE" \
        | gzip > "$TARGET"
    echo "==> Done: $(du -h "$TARGET" | cut -f1)"
    echo "Restore with:"
    echo "  gunzip -c $TARGET | docker compose --env-file .env -f infra/compose.yaml exec -T mariadb mariadb -u $DB_USERNAME -p$DB_PASSWORD $DB_DATABASE"
fi
