# Smart Commerce Platform

Mobile-first, configurable commerce platform. Generic retail commerce at the
core; the food-specific parts (menus, modifiers, kitchen, daily portions) are
extensions on top, so a store selling packaged goods needs neither a menu nor a
kitchen ticket.

`CLAUDE.md` is the architectural source of truth.
[`docs/database/DATABASE_SPEC.md`](docs/database/DATABASE_SPEC.md) is the data-model
source of truth. Read both before changing anything structural.

**Current milestone: Phase 01 — Foundation.** Workspace, Laravel API bootstrap,
MariaDB and Redis wiring, the first migrations, and CI. No business features and
no AI, by design.

**Deployment target: a shared hosting account**, not a Docker host — see the
approved decision of 2026-12-03 in `CLAUDE.md` §2 and
[`infra/deploy/README.md`](infra/deploy/README.md). Docker here is a local
development tool and builds nothing that gets deployed.

---

## Stack

| Concern        | Choice                                            | Pinned                             |
| -------------- | ------------------------------------------------- | ---------------------------------- |
| Backend        | Laravel, modular monolith                         | PHP 8.4, Laravel 13.45             |
| Database       | MariaDB + Eloquent                                | MariaDB 10.6.24                    |
| Cache / queues | Redis + Laravel Queues, drained by cron           | Redis 7.4                          |
| Auth           | Sanctum, Policies/Gates, store-scoped RBAC        | Sanctum 4.3                        |
| Web            | Next.js App Router, React, Tailwind + shadcn/ui   | Next 15.1, React 19                |
| Serving        | LiteSpeed on the hosting account; static exports  | LiteSpeed 6.3                      |
| PHP quality    | Pint, PHPStan/Larastan level 8, Pest              | Pint 1.32, Larastan 3.14, Pest 5.3 |
| Repository     | Composer for PHP, pnpm + Turborepo for JavaScript | pnpm 10.34                         |

There is no Horizon, no Reverb, no Prometheus and no Nginx: the account runs
none of them, and the decision record says why. Commit `composer.lock` and
`pnpm-lock.yaml`.

## Layout

```text
apps/
  api/            Laravel API; the queue and scheduler are cron, not services
    app/Modules/  one directory per bounded module, four layers each
    app/Shared/   cross-cutting: Money, ErrorCode, middleware, outbox
  customer-web/   Next.js storefront, built as a static export
  admin-web/      Next.js operations dashboard, built as a static export
packages/
  api-contracts/  error codes, headers, route table, shared enums and money type
  ui/             Tailwind preset and shared UI primitives
  config/         shared ESLint, TypeScript and Prettier configs
infra/
  compose.yaml    local only: MariaDB, Redis and a PHP 8.4 toolbox image
  php/            the toolbox image; never deployed
  mariadb-init/   creates the test database on first boot
  deploy/         the release script, cron lines and document-root files
  scripts/        bootstrap-dev.sh, db-backup.sh, export-openapi.sh
docs/             architecture, api, database, specifications, development
```

PHP dependencies are managed by Composer and JavaScript by pnpm. Turborepo
orchestrates the JavaScript workspaces only — it never drives PHP.

## Prerequisites

- Docker with Compose v2 (`docker compose version`) — the only hard requirement
- Node.js 22.11+ and pnpm 10+, to work on the web apps outside Docker
- PHP 8.4 and Composer, only if you want to run artisan on the host

### The checkout must sit on a filesystem with symlinks

pnpm links workspace packages with symlinks, so the repository has to live on
**NTFS, APFS, ext4 or btrfs**. On **exFAT or FAT32 `pnpm install` fails** with
`EISDIR`, and no pnpm setting avoids it. Composer and the Docker builds are
unaffected — only the JavaScript workspaces need this. Check with:

```bash
df -T .
```

## Setup

One script does all of it, and is safe to re-run:

```bash
./infra/scripts/bootstrap-dev.sh
```

It copies `.env` and `apps/api/.env` from their examples, builds the PHP
toolbox image, starts MariaDB and Redis, installs both dependency trees,
generates `APP_KEY`, migrates and seeds.

By hand, if you would rather see each step:

```bash
cp .env.example .env
cp apps/api/.env.example apps/api/.env
pnpm infra:up                       # MariaDB and Redis
docker compose --env-file .env -f infra/compose.yaml run --rm php composer install
pnpm api:artisan key:generate --force
pnpm api:migrate                    # explicit, never part of startup
pnpm api:seed
pnpm install
```

Then run the things that serve traffic:

```bash
pnpm api:serve     # API on http://127.0.0.1:8000
pnpm dev           # storefront on :3001, dashboard on :3002
```

| Service         | URL                                |
| --------------- | ---------------------------------- |
| Storefront      | http://127.0.0.1:3001              |
| Admin dashboard | http://127.0.0.1:3002              |
| API             | http://127.0.0.1:8000/api/v1       |
| Liveness        | http://127.0.0.1:8000/health/live  |
| Readiness       | http://127.0.0.1:8000/health/ready |

MariaDB and Redis bind to `127.0.0.1` only. There is no gateway container and
no Horizon dashboard: in production LiteSpeed serves the API and the two static
exports, and the queue is a cron entry (see
[`infra/deploy/README.md`](infra/deploy/README.md)).

The dashboard authenticates with a session cookie, so the page and the API have
to share an origin for the browser to send it; `NEXT_PUBLIC_API_BASE_URL` in
`apps/admin-web/.env.local` points it at the API. The demo seeder creates one
staff account per role — `owner@example.test`, `manager@example.test`,
`cashier@example.test`, `kitchen@example.test` — all with the password
`password`, and only outside production.

The queue and the scheduler do not run on their own, locally or in production;
drive them by hand while developing. `api:drain` is the one to reach for: a
domain event reaches the queue only after `outbox:dispatch` has published it,
so `queue:work` alone usually finds nothing to do.

```bash
pnpm api:drain      # outbox:dispatch, then queue:work
pnpm api:schedule
```

## Commands

Backend (each runs in the PHP toolbox container; `pnpm api:*` wraps them):

| Command                  | Does                                     |
| ------------------------ | ---------------------------------------- |
| `pnpm api:serve`         | Serve the API on `127.0.0.1:8000`        |
| `pnpm api:pint`          | Laravel Pint, fix mode                   |
| `pnpm api:stan`          | PHPStan / Larastan level 8               |
| `pnpm api:test`          | Pest, against real MariaDB               |
| `pnpm api:check`         | Pint check, PHPStan and Pest in sequence |
| `pnpm api:migrate`       | Run migrations                           |
| `pnpm api:seed`          | Seed roles, permissions and a demo store |
| `pnpm api:drain`         | Publish the outbox, then drain the queue |
| `pnpm api:queue`         | Drain the queue once and exit            |
| `pnpm api:schedule`      | One `schedule:run` tick                  |
| `pnpm api:artisan <cmd>` | Any artisan command                      |
| `pnpm api:openapi`       | Regenerate `docs/api/openapi.json`       |

Frontend:

| Command                        | Does                                   |
| ------------------------------ | -------------------------------------- |
| `pnpm dev`                     | Both web apps in watch mode            |
| `pnpm build`                   | Static export of both apps into `out/` |
| `pnpm lint` / `pnpm typecheck` | ESLint / TypeScript                    |
| `pnpm format:check`            | Prettier (CI runs this)                |

Infrastructure:

| Command                        | Does                                 |
| ------------------------------ | ------------------------------------ |
| `pnpm infra:up` / `infra:down` | Start / stop MariaDB and Redis       |
| `pnpm infra:logs`              | Follow their logs                    |
| `pnpm infra:config`            | Validate `infra/compose.yaml`        |
| `infra/deploy/deploy.sh`       | Cut a release on the hosting account |
| `infra/scripts/db-backup.sh`   | Logical backup, local or over SSH    |

## Conventions worth knowing before the first commit

- **Money is exact.** VND is whole đồng in `BIGINT` and PHP `int`, wrapped in
  `App\Shared\Domain\ValueObject\Money`, and serialised to JSON as a decimal
  string. No floats anywhere near a price.
- **Timestamps are UTC** (`DATETIME`); opening hours, menu schedules and
  daily quotas are evaluated in the store's own timezone, default
  `Asia/Ho_Chi_Minh`.
- **Layers.** Each module has `Domain/`, `Application/`, `Infrastructure/`,
  `Presentation/`. `tests/Unit/ArchitectureTest.php` fails the build if
  `Domain/` touches Eloquent, facades or HTTP.
- **Store scope is two checks, not one.** Every admin operation needs the role
  permission _and_ an active membership of that store. The convention is
  `->middleware(['auth:sanctum', 'store.resolve', 'store.can:<permission>'])`.
  Store context never comes from a query parameter.
- **Payments in MVP are `CASH` and `BANK_TRANSFER` only.** A generated VietQR is
  not a payment confirmation; authorized staff confirm the actual bank credit.
- **MariaDB is the source of truth.** Redis is cache and queue transport.
- **Migrations are reviewed and run as a deploy job.** Never `migrate:fresh`,
  `db:wipe` or `migrate:refresh` against anything shared.
- Every change ships with tests and, where relevant, a migration and an
  OpenAPI update.

## Documentation

- [Architecture overview](docs/architecture/overview.md)
- [API conventions](docs/api/README.md) — and the generated
  [OpenAPI document](docs/api/openapi.json)
- [Database and migrations](docs/database/README.md)
- [Data model specification](docs/database/DATABASE_SPEC.md)
- [Local development](docs/development.md)
- [Open decisions](docs/specifications/open-decisions.md)
