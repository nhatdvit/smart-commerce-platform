# Local development

Day-to-day work on the stack, and what to do when it misbehaves. First-time
setup is in the [root README](../README.md).

Local development runs **MariaDB and Redis in Docker** plus a **PHP 8.4 toolbox
image**; the API, the queue and the two frontends run from the checkout.
Production is a shared hosting account and runs no containers at all
(CLAUDE.md §2, decision of 2026-12-03), so nothing here describes a deployment
— that is [infra/deploy/README.md](../infra/deploy/README.md).

Throughout, this is the Compose invocation — run from the repository root so
`--env-file` finds `.env`:

```bash
docker compose --env-file .env -f infra/compose.yaml
```

`pnpm infra:up`, `infra:down`, `infra:logs` and the `pnpm api:*` scripts are
thin wrappers around it.

## Daily loop

```bash
pnpm infra:up
```

Starts MariaDB 10.6.24 and Redis 7.4, both bound to `127.0.0.1` only, and waits
for them to report healthy. MariaDB is pinned to the patch the hosting account
runs: 10.6 is where `SKIP LOCKED` arrived and where a generated column still
refuses to be built from a foreign-key column, so a schema that migrates here
has to migrate there.

Then the API and the frontends:

```bash
pnpm api:serve     # http://127.0.0.1:8000
pnpm dev           # both Next.js apps
```

Stop the containers without destroying data:

```bash
pnpm infra:down
```

`docker compose ... down -v` **deletes the database volume**. Use it only when
you want a clean slate.

## The queue and the scheduler

Neither runs on its own locally, because neither runs as a daemon in
production: both are cron entries on the hosting account, one minute apart
(there is no Horizon). Drive them by hand when you need to:

```bash
pnpm api:drain       # outbox:dispatch, then queue:work --stop-when-empty
pnpm api:queue       # queue:work --stop-when-empty, on its own
pnpm api:schedule    # one schedule:run tick
```

A job therefore waits up to about 60 seconds in production. If something looks
like it never happened, run `pnpm api:drain` before assuming a bug.

**Reach for `api:drain`, not `api:queue`.** A business transaction does not
dispatch its domain event directly; it appends a row to `outbox_events`, and
`outbox:dispatch` is what turns that row into a queued job (CLAUDE.md section
6). So `queue:work` on its own finds an empty queue and the event never
arrives. Confirming a bank transfer is the clearest case: `ConfirmPayment`
writes `payment.confirmed` to the outbox, and `AdvanceOrderOnPaymentConfirmed`
is what moves the order `PENDING_PAYMENT -> PLACED`. Until both commands have
run, the order stays `PENDING_PAYMENT` with its payment already `PAID` - a
real state staff can still confirm by hand, but not the one you were
expecting to see.

## After pulling changes

A changed `composer.lock` needs a reinstall; new migrations need applying:

```bash
pnpm api:artisan -- --version >/dev/null   # warms the toolbox image
docker compose --env-file .env -f infra/compose.yaml run --rm php composer install
pnpm api:migrate
```

A changed `infra/php/Dockerfile` needs a rebuild:

```bash
docker compose --env-file .env -f infra/compose.yaml build php
```

For the web apps, `pnpm install` as usual.

## Checking things are healthy

```bash
curl -s 127.0.0.1:8000/health/ready
```

`{"status":"ok","checks":{"database":{"status":"up"},"redis":{"status":"up"}}}`
means this instance can serve traffic. A 503 names the dependency that is down.

`/health/live` answers without touching any dependency.

## Quality gates

```bash
pnpm api:check
```

Runs Pint (style), PHPStan/Larastan level 8 (static analysis) and Pest (tests)
in sequence — the same three CI runs. Individually:

```bash
pnpm api:pint
pnpm api:stan
pnpm api:test
```

Tests run against real MariaDB. `smart_commerce_test` is created on first boot
by `infra/mariadb-init/`. SQLite would not do: row locking with `SKIP LOCKED`,
the stored generated columns that stand in for the partial indexes MariaDB
lacks, and CHECK constraints are all load-bearing (CLAUDE.md §12).

## Inspecting data

```bash
docker compose --env-file .env -f infra/compose.yaml exec mariadb \
  mariadb -u scp_app -p smart_commerce
```

Tinker and logs:

```bash
pnpm api:artisan tinker
pnpm api:artisan pail
```

Queue depth, without a dashboard:

```bash
docker compose --env-file .env -f infra/compose.yaml exec redis \
  redis-cli --scan --pattern '*queues*'
```

## Troubleshooting

### `app:validate-config` refuses to start

It lists every problem it found rather than the first. The usual ones are an
empty `APP_KEY` (`pnpm api:artisan key:generate`), or `DB_CONNECTION` set to
anything but `mariadb` — the application refuses other drivers on purpose,
because the schema depends on behaviour SQLite and plain MySQL do not share.

### `SQLSTATE[HY000] [2002]` connecting to the database

MariaDB is not up, or `DB_HOST` is wrong for where you are calling from. Inside
the toolbox container it is the service name `mariadb`; from the host it is
`127.0.0.1`. `pnpm infra:up` waits for health, so a failure right after it
usually means the container exited — check `pnpm infra:logs`.

### Migration drift or a failed migration

`php artisan migrate:status` shows what ran. Never `migrate:fresh` against
anything you care about; locally it is fine, and `pnpm api:migrate` after a
`down -v` rebuilds from nothing.

### A generated column or CHECK constraint is rejected

MariaDB refuses a stored generated column built from a foreign-key column, and
a CHECK constraint that references a column an `ON DELETE SET NULL` could
blank. Both are deliberate on its side and both bit us during the conversion —
`infra/deploy/README.md` and the migration comments say what to do instead
(compute the flag from a non-FK column; make the foreign key `RESTRICT`).

### Changes to `config/` have no effect

Something cached them. `pnpm api:artisan config:clear`. The deploy script
caches config, routes and views on the host; locally nothing should.

### `pnpm install` fails with `EISDIR: ... symlink`

The checkout is on exFAT or FAT32, which has no symlinks, and pnpm needs them
to link workspace packages. Move the repository to NTFS, APFS, ext4 or btrfs.
Confirm with `df -T .`.

### The Next.js build fails with "not supported with output: export"

Something added middleware, a route handler or a server action. Those need a
Node process, and there is none in production — the apps ship as static files
served by LiteSpeed. Either do the work in the API instead, or bring the change
to the architecture decision; do not turn the export off to make the build pass.

### `pnpm audit` fails on picomatch

The `Dependency audit` job runs `pnpm audit --audit-level high`. One advisory is
suppressed, in `pnpm.auditConfig.ignoreGhsas` in the root `package.json`:

- **GHSA-fc5q-39xc-vjpf** — picomatch, ReDoS through single-branch repeated
  extglobs, high.

It is suppressed because it cannot be fixed, not because it is inconvenient.
The advisory reports `first_patched_version: null`, and `4.0.7` — the newest
version picomatch has ever published — is itself inside the vulnerable range
`<=4.0.7`. There is nothing to upgrade to, and no `overrides` entry would help,
because an override needs a safe version to point at. It reaches the tree only
as a transitive devDependency of `admin-web`:

```text
tailwindcss 3.4.17 > chokidar > anymatch   > picomatch
tailwindcss 3.4.17 > sucrase  > tinyglobby > picomatch
```

Both paths are build-time only; picomatch is never bundled into a shipped page.
The attack needs an attacker-controlled glob pattern, and the only globs that
reach it here are the `content` paths written in `tailwind.config`.

This advisory was published on 2026-10-19 and started failing CI on 2026-11-18
without any dependency change on our side — `pnpm audit` resolves against the
live advisory database, so a green run does not stay green.

**Check whether it can be removed:**

```bash
npm view picomatch versions --json
```

If a version above `4.0.7` exists, run `pnpm update picomatch -r`, delete the
`pnpm.auditConfig` block and its note in `package.json`, and confirm that
`pnpm audit --audit-level high` still exits 0.

Keep the list at this one entry. The gate stays at `--audit-level high` for
everything else: `pnpm audit --audit-level moderate` still exits 1 on the four
moderate advisories, which is the intended behaviour and shows the check itself
is not disabled.

## Resetting everything

```bash
docker compose --env-file .env -f infra/compose.yaml down -v
```

Destroys all local data, including the seeded store and any test orders. Then
re-run `./infra/scripts/bootstrap-dev.sh`.
