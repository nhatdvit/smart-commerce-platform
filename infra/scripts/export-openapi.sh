#!/usr/bin/env bash
# Regenerate the committed OpenAPI document at docs/api/openapi.json.
#
#   ./infra/scripts/export-openapi.sh        (or: pnpm api:openapi)
#
# Run this whenever an endpoint, Form Request or API Resource changes:
# CLAUDE.md section 8 requires the OpenAPI document to be maintained, and
# section 12 requires it updated in the same change as the code. CI diffs the
# result, so a stale document fails the build rather than quietly misleading
# clients.
#
# It runs in the php toolbox container because Scramble reads the real routes
# and config, and because the toolbox is the one PHP 8.4 every machine has. It
# does NOT go through a web server: a relative server URL would otherwise be
# resolved against whichever Host header was used, and the committed file
# would claim the API lives on that hostname.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT_DIR"

PHP=(docker compose --env-file .env -f infra/compose.yaml run --rm -T php)
TARGET="docs/api/openapi.json"
# The toolbox mounts apps/api at /app, so this path is the same file on disk.
GENERATED="apps/api/storage/app/openapi.json"

echo "==> Generating the document"
"${PHP[@]}" php artisan config:clear --no-interaction >/dev/null
"${PHP[@]}" php artisan scramble:export --path=storage/app/openapi.json >/dev/null

[ -f "$GENERATED" ] || { echo "Scramble wrote nothing to ${GENERATED}" >&2; exit 1; }

# Pretty-print with stable flags so a diff shows contract changes rather than
# formatting noise, and so Vietnamese text and URLs stay readable.
echo "==> Formatting"
# The PHP below is single-quoted on purpose: $path and $document are PHP
# variables and must reach php -r unexpanded by the shell.
# shellcheck disable=SC2016
"${PHP[@]}" php -r '
    $path = $argv[1];
    $document = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    file_put_contents($path, json_encode(
        $document,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ) . PHP_EOL);
' storage/app/openapi.json

echo "==> Copying to ${TARGET}"
mkdir -p "$(dirname "${TARGET}")"
cp "$GENERATED" "$TARGET"

echo "==> Done: $(wc -c < "${TARGET}") bytes"
echo "    Review the diff before committing - it is the client-facing contract."
