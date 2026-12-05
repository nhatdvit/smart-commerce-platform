# Deploying to the shared hosting account

Production is an OnePanel / CloudLinux account, not a Docker host
(CLAUDE.md section 2, decision of 2026-12-03). A release is a git checkout plus
`composer install`, switched into place with a symlink. Nothing here builds or
pushes an image.

## What runs where

| Piece                             | Where it runs                                           |
| --------------------------------- | ------------------------------------------------------- |
| API                               | the account's PHP 8.4 under LiteSpeed                   |
| Queue                             | `queue:work --stop-when-empty` from cron, once a minute |
| Scheduler                         | `schedule:run` from cron, once a minute                 |
| Customer web                      | static export, served as plain files                    |
| Admin web                         | static export, served as plain files                    |
| Database                          | the account's MariaDB 10.6                              |
| Cache / session / queue transport | the account's Redis, over a unix socket                 |

## Layout on the host

Everything lives outside the document root, so a misconfigured rule can never
serve `.env` or `vendor/`:

```
~/apps/smart-commerce/
├── releases/20261204T1830Z/     one git checkout per release
├── shared/
│   ├── .env                     never in git, never overwritten by a release
│   └── storage/                 uploads and logs, survive every release
└── current -> releases/20261204T1830Z
```

The API's document root stays `~/domains/<api-domain>/public_html` and holds
exactly two files, both committed here: `api.htaccess` (renamed `.htaccess`)
and `api-index.php` (renamed `index.php`). They point at `current`, so a
release switch needs no change inside the document root and the switch itself
is one atomic symlink update.

## What is already on the account

Measured over SSH on 2026-12-04, so the runbook below is not guesswork:

| Needed by               | Present                                                     |
| ----------------------- | ----------------------------------------------------------- |
| `composer`              | `/usr/local/bin/composer`                                   |
| `git`                   | `/usr/bin/git`                                              |
| `flock` (queue cron)    | `/usr/bin/flock`                                            |
| `rsync`, `unzip`, `tar` | `/usr/bin/`                                                 |
| PHP for the web         | **8.5** on all three existing domains                       |
| PHP on the command line | **8.1.34** — this is what cron and SSH get                  |
| PHP 8.4 / 8.5 binaries  | `/opt/alt/php84/usr/bin/php` 8.4.28, `php85` 8.5.13         |
| MariaDB                 | 10.6.24                                                     |
| Cron                    | full five-field crontab, 0 of 100 used                      |
| Site isolation          | off on all three domains, so the account Redis is reachable |

Two things are **not** ready out of the box, and steps 1 and 3 below deal with
them.

**The web and the command line run different PHP.** The domains serve on 8.5,
which satisfies `^8.4` already; but `php` over SSH and in cron is 8.1, and
`composer install` would fail its platform check there. `deploy.sh` resolves
`/opt/alt/php85` or `/opt/alt/php84` itself and refuses to run on anything
older, so the release path is covered — the cron lines below still need the
full path written out.

**Neither 8.4 nor 8.5 has `redis` or `intl`.** Measured on both: `bcmath`,
`pdo_mysql` and `zip` are there, the other two are not. They are enabled per
PHP version in the panel.

**Redis is switched off.** `~/.managecache/` does not exist until it is started.

Addon domains live at `~/domains/<domain>/public_html`; the main domain, and
`noithatducphat.net` with it, is `~/public_html`.

## First-time setup

1. **Enable Redis** once, in the panel under _Quan ly bo nho dem_ → _Bo dem doi
   tuong_. It ships disabled. Note the socket path it shows.
2. **Create the database and user** in _Quan ly MySQL_. One user per database is
   all the panel offers, so the API user owns the schema; the separate
   migration role the PostgreSQL setup had has no equivalent here.
3. **Enable `redis` and `intl`, and lift the command-line PHP.** Both happen in
   _Bo chon PHP_, and the page mixes two different settings:

   - the version buttons **at the top** are the **account** version, which is
     what `php` resolves to over SSH and in cron. It is 8.1. Move it to 8.4 or
     8.5.
   - the dropdown **per domain** is what LiteSpeed serves that domain with.
     All three existing domains are already on 8.5, so the API domain needs
     nothing beyond being created.

   Then tick `bcmath`, `pdo_mysql`, `redis`, `intl` and `zip` under _Tien ich
   mo rong PHP_. **The extension set is per PHP version.** Measured on
   2026-12-04, neither 8.4 nor 8.5 had `redis` or `intl`; both had `bcmath`,
   `pdo_mysql` and `zip`. The _Cai dat nhanh_ → _Laravel_ preset on the same
   page enables a sensible set in one click.

   Verify over SSH before going further — `deploy.sh` checks the same things
   and refuses to cut a release if they are missing:

   ```sh
   /opt/alt/php85/usr/bin/php -v
   /opt/alt/php85/usr/bin/php -m | grep -E '^(bcmath|pdo_mysql|redis|intl)$'
   ```

   If `redis` cannot be enabled, set `REDIS_CLIENT=predis` in the shared `.env`.
   `predis/predis` is already a dependency, so nothing needs installing: it is
   a pure-PHP client that needs no extension, at some cost in throughput.
   `deploy.sh` reads that value and drops `redis` from the extensions it
   insists on, so the release goes through.

4. **Add an SSH key** under _Tinh nang nang cao_ → _Quan Ly SSH_.
5. Create the tree and the shared `.env`:

   ```sh
   mkdir -p ~/apps/smart-commerce/{releases,shared/storage}
   cp /path/to/apps/api/.env.example ~/apps/smart-commerce/shared/.env
   # then edit it: APP_ENV=production, APP_DEBUG=false, APP_KEY,
   # DB_*, and REDIS_HOST=<socket path> with REDIS_PORT=0
   ```

6. Copy the document-root files:

   ```sh
   cp infra/deploy/api.htaccess   ~/domains/<api-domain>/public_html/.htaccess
   cp infra/deploy/api-index.php  ~/domains/<api-domain>/public_html/index.php
   ```

7. Install the cron entries (below).

## Releasing

From a machine with the repository and SSH access:

```sh
infra/deploy/deploy.sh <ssh-host> --ref main
```

The script never runs migrations on its own. Run them as their own step, after
reviewing what is pending (CLAUDE.md section 9):

```sh
ssh <ssh-host> 'cd ~/apps/smart-commerce/current/apps/api && php artisan migrate --pretend'
infra/deploy/deploy.sh <ssh-host> --ref main --with-migrations
```

Rolling back is re-pointing the symlink at the previous release:

```sh
ssh <ssh-host> 'ln -sfn ~/apps/smart-commerce/releases/<previous> ~/apps/smart-commerce/current'
```

A rollback does **not** undo a migration. Keep migrations backward compatible
with the release before them, exactly as section 9 already requires.

## One hostname for both

When there is only one hostname to spend - a temporary or staging host -
[`single-domain.htaccess`](single-domain.htaccess) puts the API and the
storefront on it together: Laravel answers `/api`, `/sanctum` and `/health`,
and every other path is a file from the storefront's static export, unpacked
into the same document root beside `index.php`.

That is not a compromise. The storefront's API client already defaults to the
relative `/api/v1`, and the images the API returns are root-relative paths such
as `/assets/food-1.jpg`, so one origin means no CORS, no absolute URL to
configure, and session cookies that work.

```sh
# built on a machine with Node, not on the account
pnpm --filter @scp/customer-web build
tar -czf storefront.tar.gz -C apps/customer-web/out .
# upload storefront.tar.gz, then on the host:
tar -xzf storefront.tar.gz -C ~/domains/<domain>/public_html
cp infra/deploy/single-domain.htaccess ~/domains/<domain>/public_html/.htaccess
cp infra/deploy/api-index.php          ~/domains/<domain>/public_html/index.php
```

The dashboard joins them at `/admin` on the same hostname. A Next export writes
absolute `/_next/...` URLs, so the web server cannot move it to a sub-path on
its own — the build has to know, which is what `NEXT_BASE_PATH` is for:

```sh
NEXT_BASE_PATH=/admin pnpm --filter @scp/admin-web build
tar -czf admin.tar.gz -C apps/admin-web/out .
# then on the host:
mkdir -p ~/domains/<domain>/public_html/admin
tar -xzf admin.tar.gz -C ~/domains/<domain>/public_html/admin
```

Its API calls are unaffected: `basePath` does not touch a raw `fetch()`, and
the client asks for the root-relative `/api/v1`, so the dashboard still reaches
Laravel on the same origin and its session cookie is still sent. The rewrite
rules above need nothing added — `/admin` resolves as a directory index and
`/admin/menu` through the same `.html` fallback every other page uses.

Leave `NEXT_BASE_PATH` unset for a dashboard that gets a hostname of its own,
which is what a real deployment should give it: the staff tool and the public
storefront then share no origin at all.

## Cron

Two entries, both once a minute, added under _Tinh nang nang cao_ → _Cong viec
Cron_. Confirm the PHP binary first: `ssh <host> 'which php'` — on CloudLinux
it is usually `/opt/alt/php84/usr/bin/php`, not `/usr/bin/php`.

```cron
* * * * * cd $HOME/apps/smart-commerce/current/apps/api && /opt/alt/php84/usr/bin/php artisan schedule:run >> $HOME/logs/schedule.log 2>&1
* * * * * /usr/bin/flock -n $HOME/.queue.lock -c 'cd $HOME/apps/smart-commerce/current/apps/api && /opt/alt/php84/usr/bin/php artisan queue:work --stop-when-empty --max-time=55 --tries=3' >> $HOME/logs/queue.log 2>&1
```

Why each part:

- **`schedule:run`, exactly one entry.** Two would run every due task twice:
  publishing an outbox event twice is survivable because consumers are
  idempotent, expiring the same stock reservation twice is not
  (CLAUDE.md section 16).
- **`--stop-when-empty`** makes the worker exit once the queue drains, so cron
  starts a fresh one next minute instead of leaving a daemon the LVE process
  limit would eventually kill anyway.
- **`--max-time=55`** bounds a long run below the next tick.
- **`flock -n`** refuses a second worker if the previous minute's run is still
  going. Without it a slow job would stack workers against a 100-process
  account shared with two other sites.
- **A job waits up to about 60 seconds.** That is the cost of having no
  long-running supervisor, and it is accepted in the decision record.

## What this account cannot do

Stated plainly so nobody looks for it:

- No Horizon dashboard, no automatic retry supervision beyond `--tries`.
- No WebSockets, so no Reverb and no realtime push.
- No Prometheus, Grafana or OpenTelemetry: logs are files under
  `shared/storage/logs`.
- No separate DDL role.
- 2 GB RAM and 2 CPU cores, shared with two unrelated WordPress sites on the
  same account.
