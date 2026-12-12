#!/bin/bash
# Runs once, on first initialisation of an empty MariaDB data directory.
#
# Creates the test database, which the application cannot create for itself:
# integration and feature tests run against real MariaDB, never SQLite,
# because row locking with SKIP LOCKED, the stored generated columns that
# stand in for partial indexes, and CHECK constraints are all load-bearing
# (CLAUDE.md section 12).
#
# It is NOT a substitute for migrations and creates no application tables.
#
# The separate migration role the PostgreSQL version created is gone: the
# shared hosting account issues one user per database through the panel, so
# development now matches what production can actually express. Least
# privilege for DDL is a thing this deployment target cannot give us, and
# pretending otherwise locally would only hide it until the first deploy.
set -euo pipefail

: "${MARIADB_DATABASE:?MARIADB_DATABASE is required}"
: "${MARIADB_USER:?MARIADB_USER is required}"

TEST_DB="${MARIADB_DATABASE}_test"

mariadb --protocol=socket -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${TEST_DB}\`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${TEST_DB}\`.* TO '${MARIADB_USER}'@'%';
FLUSH PRIVILEGES;
SQL

echo "mariadb-init: ensured database ${TEST_DB} for ${MARIADB_USER}"
