#!/usr/bin/env bash
# Put the Next.js static exports into a document root on the hosting account.
#
#   infra/deploy/deploy-web.sh <ssh-host> --web-root <path> [options]
#
#   --web-root PATH    document root on the host (required)
#   --mode MODE        single     storefront at /, dashboard at --base-path,
#                                Laravel answering /api (the default, and what
#                                production runs: one hostname for everything)
#                      storefront  storefront alone on its own hostname
#                      admin       dashboard alone on its own hostname
#   --base-path PATH   where the dashboard is mounted in single mode (/admin)
#   --no-build         the out/ directories are already built
#   --dry-run          report what would change on the host, change nothing
#
# Separate from deploy.sh because the two halves are released differently: the
# API is a release directory switched by a symlink, while the frontends are a
# document root synchronised in place. No Node process runs in production
# (CLAUDE.md section 2), so what ships here is plain files.
set -euo pipefail

usage() {
    sed -n '2,19p' "$0" | sed 's/^# \{0,1\}//'
    exit "${1:-1}"
}

HOST=""
WEB_ROOT=""
MODE="single"
BASE_PATH="/admin"
BUILD=1
DRY_RUN=0

while [ $# -gt 0 ]; do
    case "$1" in
        --web-root) WEB_ROOT="${2:?--web-root needs a path}"; shift 2 ;;
        --mode) MODE="${2:?--mode needs single, storefront or admin}"; shift 2 ;;
        --base-path) BASE_PATH="${2:?--base-path needs a path}"; shift 2 ;;
        --no-build) BUILD=0; shift ;;
        --dry-run) DRY_RUN=1; shift ;;
        -h|--help) usage 0 ;;
        -*) echo "unknown option: $1" >&2; usage ;;
        *) HOST="$1"; shift ;;
    esac
done

[ -n "$HOST" ] || usage
[ -n "$WEB_ROOT" ] || { echo "--web-root is required" >&2; usage; }

case "$MODE" in
    single|storefront|admin) ;;
    *) echo "--mode must be single, storefront or admin, not '$MODE'" >&2; exit 1 ;;
esac

case "$BASE_PATH" in
    /*) ;;
    *) echo "--base-path must start with a slash" >&2; exit 1 ;;
esac

REPO_ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$REPO_ROOT"

# Checked before the build rather than after it: a build takes minutes, and
# finding out then that the tool which moves the files is missing is a waste of
# all of them. Git Bash on Windows does not ship rsync; the GitHub runner has
# it, so this only ever bites a release done by hand from a laptop.
command -v rsync >/dev/null || {
    echo "rsync is not on PATH, so there is nothing to copy the files with" >&2
    exit 1
}

WANT_STOREFRONT=0
WANT_ADMIN=0
[ "$MODE" = admin ] || WANT_STOREFRONT=1
[ "$MODE" = storefront ] || WANT_ADMIN=1

# A static export writes absolute /_next/... URLs, so a dashboard served from a
# sub-path has to be built knowing it: no rewrite rule can move it afterwards.
ADMIN_BASE_PATH=""
[ "$MODE" = single ] && ADMIN_BASE_PATH="$BASE_PATH"

if [ "$BUILD" = 1 ]; then
    command -v pnpm >/dev/null || { echo "pnpm is not on PATH" >&2; exit 1; }
    if [ "$WANT_STOREFRONT" = 1 ]; then
        echo "--> building the storefront"
        pnpm --filter @scp/customer-web build
    fi
    if [ "$WANT_ADMIN" = 1 ]; then
        echo "--> building the dashboard${ADMIN_BASE_PATH:+ for $ADMIN_BASE_PATH}"
        NEXT_BASE_PATH="$ADMIN_BASE_PATH" pnpm --filter @scp/admin-web build
    fi
fi

# The same assertion CI makes: `output: 'export'` is what allows a deployment
# with no Node process, and a config edit could turn it off quietly.
EXPORTS=()
[ "$WANT_STOREFRONT" = 0 ] || EXPORTS+=(apps/customer-web)
[ "$WANT_ADMIN" = 0 ] || EXPORTS+=(apps/admin-web)

for app_dir in "${EXPORTS[@]}"; do
    [ -f "$app_dir/out/index.html" ] || {
        echo "$app_dir/out/index.html is missing - run without --no-build" >&2
        exit 1
    }
done

# A dashboard built without its sub-path looks fine and then asks for
# /_next/... at the root, where nothing answers. Catch it here rather than in a
# browser: the asset URLs are written into the exported HTML.
if [ "$WANT_ADMIN" = 1 ] && [ -n "$ADMIN_BASE_PATH" ]; then
    grep -q "$ADMIN_BASE_PATH/_next/" apps/admin-web/out/index.html || {
        echo "the dashboard export does not carry $ADMIN_BASE_PATH - rebuild it:" >&2
        echo "  NEXT_BASE_PATH=$ADMIN_BASE_PATH pnpm --filter @scp/admin-web build" >&2
        exit 1
    }
fi

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

echo "--> assembling the document root"
if [ "$WANT_STOREFRONT" = 1 ]; then
    cp -R apps/customer-web/out/. "$STAGE/"
fi
if [ "$WANT_ADMIN" = 1 ]; then
    if [ -n "$ADMIN_BASE_PATH" ]; then
        mkdir -p "$STAGE$ADMIN_BASE_PATH"
        cp -R apps/admin-web/out/. "$STAGE$ADMIN_BASE_PATH/"
    else
        cp -R apps/admin-web/out/. "$STAGE/"
    fi
fi

# The rewrite rules and the API entry point are committed files, so the
# document root is reproducible from the repository and a release never
# depends on someone having copied them by hand (infra/deploy/README.md).
if [ "$MODE" = single ]; then
    cp infra/deploy/single-domain.htaccess "$STAGE/.htaccess"
    cp infra/deploy/api-index.php "$STAGE/index.php"
else
    cp infra/deploy/web.htaccess "$STAGE/.htaccess"
fi

# --chmod is quoted because its comma belongs to rsync, not to the array:
# unquoted, shellcheck reads it as an attempt to separate two elements with a
# comma (SC2054) and refuses the file.
RSYNC_OPTS=(-rlptz --delete-after "--chmod=D755,F644")

# Deleting what the build no longer produces is the point - a stale page would
# otherwise be served forever - but these belong to the account, not to us: the
# panel writes an ACME challenge to renew the certificate, LiteSpeed drops a
# log, and .user.ini carries per-directory PHP settings.
for owned_by_the_account in .well-known cgi-bin error_log .user.ini .htpasswd; do
    RSYNC_OPTS+=(--exclude "/$owned_by_the_account")
done

# A storefront-only sync shares its document root with the dashboard in the
# single-hostname layout, and has no business deleting it.
[ "$MODE" != storefront ] || RSYNC_OPTS+=(--exclude "$BASE_PATH/")

if [ "$DRY_RUN" = 1 ]; then
    RSYNC_OPTS+=(--dry-run --itemize-changes)
    echo "--> dry run against ${HOST}:${WEB_ROOT}"
else
    echo "--> syncing to ${HOST}:${WEB_ROOT}"
fi

# --delete-after, not --delete: every new file lands before anything is
# removed, so a page is never served next to the hashed chunk it replaced.
rsync "${RSYNC_OPTS[@]}" "$STAGE/" "${HOST}:${WEB_ROOT}/"

if [ "$DRY_RUN" = 1 ]; then
    echo "==> dry run only, nothing changed"
    exit 0
fi

echo "==> ${MODE} is live at ${HOST}:${WEB_ROOT}"
