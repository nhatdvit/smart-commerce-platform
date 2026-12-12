# CLAUDE.md — Smart Commerce Platform

> Project instructions for Claude Code. This file is the architectural source of truth for implementation decisions. Read it before planning, coding, reviewing, or deploying. If a requested change conflicts with this document, explain the trade-off and ask for approval before changing architecture.

## 1. Product vision and scope

Build a mobile-first, multi-store, configurable commerce and ordering platform. The first vertical is Vietnamese breakfast and beverages (bánh mì, xôi, phở, bún, coffee, combos), but the core must support general physical products, packaged goods and retail without requiring a rewrite. Food-specific menus, modifiers, kitchen workflows and portion inventory belong in optional domain modules; appointment-based services are future scope and require their own booking model. Customers browse a scheduled menu, customize items, add to cart, order, pay, and track orders. Staff manage menus, orders, kitchen, inventory, and reports. **AI is not part of MVP**; preserve clean business APIs and structured product data for future AI chat, recommendations, and cart operations.

### Delivery stages
1. **MVP:** Customer web, admin web, store setup, catalog, scheduled menus, cart, checkout, orders, MVP payments (cash on pickup/delivery and bank transfer with dynamically generated VietQR), basic admin and notifications.
2. **Operations:** Kitchen display, realtime, reservations/preorders, inventory limits, promotions, reporting, RBAC refinements.
3. **AI (later):** LLM tools for live menus, availability, product search, recommendations, cart assistance, and order status.
4. **Scale:** More stores, loyalty, POS integration, mobile apps, forecasting.

Do not implement speculative AI infrastructure in Phase 1.

## 2. Approved technology stack

| Concern | Decision |
|---|---|
| Customer web | Next.js + React + TypeScript |
| Admin web | Next.js + React + TypeScript |
| UI | Tailwind CSS + shadcn/ui; mobile-first, accessible |
| Backend | PHP 8.4+ and a supported stable Laravel release; pin tested compatible versions |
| Database | MariaDB 10.6 (was PostgreSQL; see the decision below) |
| ORM / migrations | Laravel Eloquent + Laravel migrations / seeders / factories |
| Cache / background jobs | Redis + Laravel Queues, drained by cron (no Horizon) |
| Realtime | Not available on the deployment target; clients recover state via REST |
| API contract | RESTful `/api/v1` + OpenAPI/Swagger |
| Validation | Laravel Form Requests, validation rules, API Resources |
| Auth / authorization | Laravel Sanctum, Policies/Gates, RBAC + store-scoped authorization |
| Storage | Local disk on the hosting account; S3-compatible adapter kept for later |
| Infra | Shared hosting under LiteSpeed; Docker is local development only |
| CI/CD | GitHub Actions |
| Observability | Structured logs to files; Sentry as configured |
| Future AI | Laravel application services and provider adapters; Python/FastAPI only if justified |
| Repository | Git monorepo; pnpm workspaces + Turborepo for Next.js frontends/packages, Composer for Laravel backend |

Pin and document compatible runtime/library versions when scaffolding. Do not assume the latest major release is compatible with all dependencies.

### Deployment target: shared hosting on MariaDB — approved decision (2026-12-03)

The platform targets an OnePanel / CloudLinux shared hosting account rather than a Docker host:
LiteSpeed 6.3.5, MariaDB 10.6.24, PHP 8.4, Node 22.22, Redis over a per-account unix socket,
2 GB RAM, 2 CPU cores, 10 GB disk, shared with two unrelated WordPress sites on the same account.
Approved by the project owner on 2026-12-03 after a capability review of the account. The rest of
this document has been brought into line with it, so nothing here contradicts a later section; what
follows is the record of what changed, what it cost and what did not move, for anyone who finds a
decision in the code and wants to know why.

**What changes**

- **PostgreSQL to MariaDB 10.6.** Development, CI and production all move together, so the three agree.
- **No Docker in production.** `infra/compose*.yaml`, the three Dockerfiles and `infra/nginx/` stop
  describing the deployed environment. Deployment is git plus Composer plus a build step over SSH,
  with LiteSpeed serving `apps/api/public` and the exported frontends. Docker stays a local-only tool.
- **Horizon to a cron-driven queue.** `queue:work --stop-when-empty --max-time=55` on a one-minute
  cron, alongside the existing `schedule:run`. Job latency becomes up to about 60 seconds.
- **Both Next.js apps ship as static exports** served by LiteSpeed. Neither carries middleware, route
  handlers or server actions, so no Node process runs in production.
- **Dropped:** Reverb and broadcasting, Prometheus, Grafana, OpenTelemetry, MinIO. Uploads go to the
  local disk under the account's quota.

**What this costs, accepted knowingly**

- **MariaDB has no partial indexes.** The 15 in this schema are not speed tuning; they carry
  invariants such as one default bank account per store, one EARN ledger row per payment, and a live
  product name unique per store while archived rows keep theirs. Each is re-expressed as a STORED
  generated column that holds NULL outside the index condition, plus a UNIQUE index on it, because a
  UNIQUE index ignores NULL rows. The non-unique ones become plain indexes with a wider scan.
- **No TIMESTAMPTZ.** 62 columns become `DATETIME` with the application writing UTC. `TIMESTAMP` was
  rejected: its range ends in 2038. Schedule evaluation stays in store-local time as section 6 requires.
- **UUID keys become `CHAR(36)`** rather than a native 16-byte type, so every index and foreign-key
  join is about 2.25 times wider. This is the main performance cost on a 2 GB account.
- **41 `gen_random_uuid()` column defaults are dropped.** The Eloquent models already generate
  `Str::uuid7()`, so the database default was a safety net, not the path taken.
- **No dev/prod parity through containers.** Local Docker still runs MariaDB 10.6 to keep the engine
  identical, but LiteSpeed, the LVE process limits and the shared CPU have no local equivalent.

**What does not change**

`FOR UPDATE SKIP LOCKED` works on MariaDB 10.6, so the outbox dispatcher keeps its concurrency
guarantee. CHECK constraints are supported from MariaDB 10.2, so all 93 survive; the four using the
PostgreSQL `~` operator move to `REGEXP`. Server-authoritative pricing, idempotent checkout, row
locking against overselling, the transactional outbox, separate order and payment state machines,
store-scoped authorization and the payment decisions recorded in section 6 are all unaffected.

## 3. Architecture rules (non-negotiable)

- **Modular Monolith first**, not microservices. Organize by bounded business module.
- Apply **Clean Architecture**, SOLID, dependency inversion, and explicit module boundaries.
- Layers per module: `domain/`, `application/`, `infrastructure/`, `presentation/`.
- Domain holds business rules and must not depend on Laravel facades, Eloquent models, HTTP, or external providers. Keep framework-specific code in adapters and infrastructure.
- Application implements use cases and coordinates transactions through interfaces.
- Infrastructure implements persistence, queues, gateways, and integrations.
- Presentation contains controllers, request validation, response mapping, and transport adapters.
- Controllers must be thin. Use Form Requests for input validation, API Resources for output, and application Actions/Use Cases for orchestration. No complex business logic or Eloquent query chains in controllers.
- Do not directly access another module's private repository/tables. Use exported application services, contracts, or domain events.
- Avoid circular module dependencies, hidden container resolution and excessive service-locator/facade use in domain logic.
- MariaDB is the source of truth. Redis is not the authoritative source for orders, payments, or stock.
- Expose reusable use cases independent of HTTP, so future AI can call the same validated operations.
- Use consistent error codes, request IDs, structured logging, and meaningful API status codes.
- All production changes require tests and migrations where applicable.

## 4. Repository layout

```text
smart-commerce-platform/
├── apps/
│   ├── customer-web/              # Next.js customer storefront
│   ├── admin-web/                 # Next.js administration
│   └── api/                       # Laravel API, queue and scheduler
│       ├── app/
│       │   ├── Modules/
│       │   │   ├── Identity/
│       │   │   ├── Store/
│       │   │   ├── Catalog/
│       │   │   ├── Menu/
│       │   │   ├── Inventory/
│       │   │   ├── Cart/
│       │   │   ├── Order/
│       │   │   ├── Payment/
│       │   │   └── Fulfillment/
│       │   ├── Shared/
│       │   └── Providers/
│       ├── bootstrap/
│       ├── config/
│       ├── database/{migrations,factories,seeders}/
│       ├── routes/api.php
│       ├── tests/{Unit,Feature}/
│       ├── composer.json
│       └── (no Dockerfile: production is the hosting account)
├── packages/{api-contracts,ui,config}/
├── infra/{php,mariadb-init,deploy,scripts}/
├── docs/{architecture,database,api,specifications}/
├── .github/workflows/
├── pnpm-workspace.yaml
├── turbo.json
└── CLAUDE.md
```

Example Laravel module (PSR-4 autoloading and service-provider registration must be configured explicitly):

```text
apps/api/app/Modules/Order/
├── Domain/{Entities,Enums,Events,Contracts}/
├── Application/{Actions,DTOs,Services}/
├── Infrastructure/{Persistence,Repositories}/
├── Presentation/{Controllers,Requests,Resources}/
└── OrderServiceProvider.php
```

Use Composer for PHP dependencies, `composer.lock` for reproducible builds and pnpm for JavaScript workspaces. Do not attempt to manage PHP with Turborepo or install Laravel packages through pnpm. Follow the Laravel version's actual application bootstrap/provider conventions; do not assume old `app/Http/Kernel.php` exists. Do not create all modules as empty scaffolds unless required for the milestone.

## 5. Backend modules and ownership

| Module | Responsibilities |
|---|---|
| Auth | Login/logout, session, refresh rotation, credentials |
| Identity | Users, roles, permissions, store membership |
| Store | Stores, hours, holidays, settings, store timezone |
| Catalog | Categories, products, variants, modifiers, attributes |
| Menu | Menus, schedules, exceptions, item availability and store pricing |
| Inventory | Daily portions, stock movements, reservations, release/commit |
| Cart | Guest/authenticated carts, items, selected modifiers |
| Pricing | Server-authoritative prices, promotions, fees, totals |
| Order | Checkout, order snapshot, lifecycle, cancellation, audit history |
| Payment | MVP: cash collection + bank transfer with dynamic VietQR and staff verification; future: reconciliation adapters/webhooks/refunds |
| Fulfillment | Pickup, delivery, scheduled collection and handoff |
| Kitchen | Kitchen queue, preparation and ready statuses |
| Customer | Customer profiles, addresses, order history |
| Loyalty | Points ledger, earning policy, reward catalogue, redemption |
| Notification | In-app, realtime, email/SMS provider adapters |
| Reporting | Sales, bestsellers, operational summaries |
| Audit | Security- and business-sensitive action history |

Infrastructure modules: Database, Cache, Queue, Storage, Health, Observability.

## 6. Core business invariants

### Flexible catalog and menu
- Model `Category → Product → ProductVariant` and `ModifierGroup → ModifierOption` with explicit join tables.
- **Products are master data; menus decide when/where/how products are sold.**
- Support per-store pricing, recurring weekday schedules, breakfast time windows, date overrides/holidays, sold-out status, daily quotas, and preorder cutoffs.
- Timezone is configurable per store; default `Asia/Ho_Chi_Minh`. Store timestamps in UTC (`DATETIME`; MariaDB has no `TIMESTAMPTZ` and `TIMESTAMP` ends in 2038), evaluate schedule in store-local time.
- Server revalidates current price, modifiers, menu schedule, availability, and pickup/delivery rules at checkout.

### Cart, order, stock
- Allow guest checkout with appropriately scoped and expiring order access; do not expose orders by guessable ID alone.
- Checkout must be **idempotent**; require an idempotency key for order creation and persist its result.
- Prevent overselling via a MariaDB transaction + row locking or conditional stock updates; do not rely solely on Redis locks/cache.
- Use stock reservations with expiration and release for pending payments where applicable.
- Order lines store immutable snapshots of name, variant, selected modifiers, unit price, quantity, discounts, fees/taxes, and totals.
- Monetary arithmetic must be exact; for VND use `BIGINT` integer đồng or an agreed `DECIMAL`, never floating-point.
- Order state and payment state are separate state machines.

### Order states
Default prepaid flow: `PENDING_PAYMENT → PLACED → CONFIRMED → PREPARING → READY → COMPLETED`.
Allow validated transitions to `CANCELLED` / `EXPIRED` under explicit rules. Cash/pay-on-pickup may progress before `PAID`. Reject invalid transitions and record status history.

### MVP payment methods — approved decision (2026-11-09)
- **Only `CASH` and `BANK_TRANSFER` are in MVP scope.** Do not implement VNPay, MoMo, card processing, payment gateways, or automatic bank reconciliation without a separate approved requirement.
- `CASH`: create an order with payment `PENDING`, allow fulfillment according to store confirmation policy, and let an authorized cashier/manager mark `PAID` **only after collecting cash**. Completing an order must not automatically mark payment as paid.
- `BANK_TRANSFER`: after server-side price/availability validation and order creation, generate a **dynamic VietQR** using the store's configured bank identifier, receiving account, exact VND amount, and unique transfer reference derived from the order code. Display QR plus copyable amount, bank/account details, and transfer reference. Do not expose bank-account management to customers.
- QR generation is **not payment confirmation**. MVP uses **manual verification by authorized staff** after checking the actual bank credit; never let the customer self-confirm `PAID`, and never treat a screenshot, QR display, or "I have transferred" click as proof of funds.
- Bank account configuration is store-scoped; validate account/bank details, restrict changes to authorized roles, and audit all changes. Support enabling/disabling the two methods per store, while ensuring at least one usable method is enabled.
- Manual confirmation records `confirmed_by`, `confirmed_at`, amount, optional bank transaction reference/evidence metadata, and an audit event; make confirmation idempotent and transactional. If the recorded amount differs from the order total, require explicit exception handling rather than auto-marking `PAID`.
- Generate unique transfer references with bank-compatible character/length rules; guard against collisions, duplicate transfers, missing/wrong references, under/overpayment, cancellations, and late transfers. Keep a manual reconciliation queue for exceptions.
- For pending bank transfers, apply configurable expiry/stock reservation rules. A transfer arriving after expiry/cancellation requires manual review/refund policy, not automatic reopening of an expired order.
- Keep a provider interface/adapter boundary for future bank transaction notifications and signed webhook reconciliation; **do not claim automated payment detection is supported by VietQR generation alone**.
- Prefer a standards-compliant VietQR/EMVCo payload or a verified QR-generation integration; ensure amount and reference are URL/payload encoded correctly and QR scans reliably on Vietnamese banking apps. Avoid reliance on an unverified third-party endpoint.

### Overpayment disposition — approved decision (2026-11-24)
- When a staff-confirmed amount exceeds what an order owes, the operator must say on the spot what becomes of the excess: `KEEP` (store keeps it — a cash round-up or a deliberate tip), `REFUND` (handed back immediately), or `DEBT` (owed back, settled later). Required whenever an overpayment is accepted; confirmation is refused with `PAYMENT_AMOUNT_MISMATCH` without it.
- This is the one exception carved out of "a general refund policy is not yet settled" below — scoped to overpayment only. Underpayment still has no structured disposition; it is accepted or refused the same way it always was.
- Recorded on the `OVERPAID` discrepancy row only (`disposition`, nullable, `NULL` for every other discrepancy type); never a new ledger or revenue line for MVP.

### Customer "I have transferred" report — approved decision (2026-11-24)
- Built: a customer may report their own bank-transfer order as transferred, with an optional receipt photo, from the post-checkout confirmation screen (`POST /orders/{order}/payment/report-transfer`, guest-token-or-session authorized the same way `cancel()`/`payment()` are).
- This **does** move `payment.status` from `PENDING` to `PROCESSING` ("chờ xác nhận thanh toán") — a transition between two already-documented, never-settled statuses, not a new one. It is still never `PAID`: only a named staff member confirming the real bank credit can do that, exactly as before. Closing the confirmation screen without reporting (`Hoàn tất` alone) leaves payment `PENDING` ("chưa thanh toán").
- The receipt, if any, is shown to staff as a reference on the confirm screen alongside the required self-entered `Số tiền thực nhận` — never auto-filled, never treated as proof, never a reason to skip the manual bank check. Stored per-payment, served only through an authorized admin endpoint (`GET /admin/payments/{payment}/receipt`), never a public media URL.
- A repeated report (same or another device) simply updates `customer_reported_at`/the receipt and is idempotent; it never regresses a payment already `PAID`/`PARTIALLY_REFUNDED`/`REFUNDED` (refused with `PAYMENT_ALREADY_CONFIRMED`), and never applies to `CASH` (refused with `VALIDATION_FAILED`).

### Order confirmation never waits on payment — approved decision (2026-12-06)
Supersedes the decision of 2026-11-25, which allowed a by-hand `PENDING_PAYMENT → CONFIRMED` only once a customer had reported their transfer. That condition hid the order itself: a bank-transfer order whose customer had not (or not yet) paid appeared on the Payments screen and nowhere else, so the counter never learned a new order had arrived. Approved by the project owner on 2026-12-06.

- **Every order is visible to staff the moment it is placed.** "Đơn hàng mới" lists every `PLACED` order and **every** `PENDING_PAYMENT` order, with no condition on `payment.status`. An order the shop cannot see is an order nobody prepares; that is the whole purpose of the screen.
- Staff may confirm the order by hand (`PENDING_PAYMENT → CONFIRMED`) from "Đơn hàng mới" or an order's detail view **with no payment check at all** — reported, unreported, verified, it makes no difference. The two confirmations happen in either order: confirm the order and settle payment later, or settle payment first (still auto-places the order via `AdvanceOrderOnPaymentConfirmed`, unchanged) and confirm it after.
- Confirming the order is never a payment action and never touches `payment.status` — that still only ever reaches `PAID` through manual confirmation by a named staff member against the real bank credit, on the Payments screen, exactly as before. **Nothing here weakens that:** a confirmed order is not a paid order, and the row's payment tag is what says whether the money arrived.
- `PENDING_PAYMENT → PLACED` by hand is still refused. Only `AdvanceOrderOnPaymentConfirmed`, reacting to a confirmed payment, reaches `PLACED` for a transfer order, so `PLACED` keeps meaning "paid, or payable on collection".
- The queue badge and the screen's "Chờ xác nhận" card both read `status_counts.PLACED + status_counts.PENDING_PAYMENT`. The separate `awaiting_payment_confirmation_count` field on `GET /admin/orders`, which existed only to express the superseded condition, is **removed**; "how many transfers need checking" is a payments question, answered on the Payments screen and the dashboard from `payment.status = PROCESSING`.

### Discount codes at checkout — approved decision (2026-12-02)
- A code is validated and priced by the server only. `POST /orders/quote` shows what it would take off and uses nothing up; `POST /orders` checks it again inside the order transaction, with the coupon row locked, and records a `coupon_redemptions` row.
- An order that is cancelled (by the customer or staff) or expires **gives the use back**. The redemption row is kept and marked released.
- The only usage limit is the code's total `usage_limit`. There is no per-customer or per-phone limit.
- One code per order. A bank-transfer order whose total comes to zero is refused.

### Dishes sold to order — built 2026-12-07, **pending the owner's approval**
Built because the menu could say only one of the two things a shop actually sells. Bánh mì is made in the morning and sold until the tray is empty; chả ốc and chả tôm are on sale every day of the year but made for the order, with two days' notice. The policy choices below are the narrowest honest reading of "preorder cutoffs", which `docs/specifications/open-decisions.md` §6 still lists as open — confirm or change them before they harden.

- `menu_items.sale_mode` is `TODAY` (off today's tray, counted in portions, collected today) or `PREORDER` (made to order, needs `preorder_lead_days` days of notice, 1–30). The admin menu screen configures it per dish; it is store-scoped menu data, not catalog data, exactly as section 6 places "when and how a product is sold".
- **A preorder item carries no portion counts at all.** `available_quantity` and `daily_capacity` are today's tray, and a dish collected in two days cannot take one off this morning's count. Enforced in the domain and by a CHECK constraint. Per-day capacity for preorders would need a table of its own and is not in this slice.
- **An order is either today's or a preorder, never half of each.** One order has one collection day, so a basket mixing the two is refused (`VALIDATION_FAILED`) at both `POST /orders/quote` and `POST /orders`. Without this, today's portions would be promised for a later day.
- A basket holding a preorder item must name `collection_date` (`Y-m-d`, the **store's own calendar**), and anything sooner than `today + max(preorder_lead_days)` in store-local time is refused. Stored as the store's midnight on that day in `orders.scheduled_at`: the shop's opening hours decide the hour, and checkout must not invent one.
- Staff may stop taking orders for a preorder dish with its `is_available` switch, which is the whole of its availability — there is no tray to empty.

### Payment states
`PENDING`, `PROCESSING`, `PAID`, `FAILED`, `PARTIALLY_REFUNDED`, `REFUNDED` (extend only with documented transitions).
- Never trust the browser redirect as proof of payment.
- Verify webhook signature/credentials, provider transaction identity, amount, currency, and target order.
- Process duplicate/out-of-order webhooks idempotently.
- Reconcile late payments after expiration; refund or manual-review rather than silently reopening expired orders.
- Do not store card credentials or secrets in logs/database.

### Domain events
- Persist business state and outbox events in the same MariaDB transaction for critical flows.
- Worker dispatches outbox records to Laravel Queue jobs/realtime/notifications with retries, idempotent consumers, dead-letter handling and monitoring.
- WebSocket events are hints; clients must recover state via REST after reconnect.

## 7. Database design conventions

Logical tables (expand into Eloquent models and reviewed Laravel migrations as work proceeds):

```text
users, roles, permissions, user_roles, store_memberships
stores, store_settings, store_hours
categories, products, product_variants
modifier_groups, modifier_options, product_modifier_groups
menus, menu_items, menu_schedules, menu_exceptions
stock_items, stock_movements, stock_reservations
carts, cart_items, cart_item_modifiers
orders, order_items, order_item_modifiers, order_status_history
payment_methods, store_bank_accounts, payments, payment_transactions, payment_events, refunds (future as needed)
customer_profiles, customer_addresses
promotions, coupons, coupon_redemptions
notifications, audit_logs, outbox_events
# Future only: ai_conversations, ai_messages, ai_tool_executions
```

- Use UUID/UUIDv7 IDs consistently, explicit foreign keys, unique constraints, and indexes.
- Store ownership is enforced by `store_id` and authorization, not by client-supplied store IDs alone.
- Index common store/date/status lookup patterns; verify query plans for hot paths.
- Add `created_at` / `updated_at`; preserve order/payment/audit records rather than hard-delete.
- Use reviewed Laravel migrations (`php artisan migrate --force` in an explicit deployment job). Never use `migrate:fresh`, `db:wipe`, `migrate:refresh` or destructive schema operations in production. Use Eloquent models and query builder; raw SQL only when justified for atomic operations, indexes or performance.
- Seed only demo data in non-production unless expressly approved.
- Backups must be restorable and stored off-host in production.

## 8. API and security contract

- Base path: `/api/v1`; maintain OpenAPI docs and generate clients/contracts where practical.
- HTTP: `200/201/204` success; `400/401/403/404/409/422/429` as appropriate.
- Validate/whitelist DTO fields, cap payload size, use cursor pagination for large lists.
- Apply rate limits, secure headers, CORS allowlist, CSRF protection for cookie-auth flows.
- Admin roles: `SUPER_ADMIN`, `STORE_OWNER`, `STORE_MANAGER`, `CASHIER`, `KITCHEN_STAFF`; customer access separately scoped.
- Every admin operation must check both role permission **and store membership/scope**.
- Prefer secure `HttpOnly`, `Secure`, appropriate `SameSite` cookies for web sessions. If using JWT, short-lived access tokens, rotating refresh tokens, revocation, and hashed persisted refresh identifiers.
- Never return internal stack traces or secrets; redact personal data and payment details in logs.
- Audit sensitive actions and enforce least privilege.
- Follow OWASP ASVS principles, dependency scanning, and secure-by-default configuration.

Initial endpoints (expand with versioned OpenAPI contracts):

```text
GET    /api/v1/stores/{id}
GET    /api/v1/menus/today
GET    /api/v1/products
GET    /api/v1/products/{id}
POST   /api/v1/carts
POST   /api/v1/carts/{id}/items
POST   /api/v1/orders/quote
POST   /api/v1/orders
GET    /api/v1/orders/{id}
GET    /api/v1/payment-methods
GET    /api/v1/orders/{id}/payment
GET    /api/v1/admin/payments
POST   /api/v1/admin/payments/{id}/confirm
PUT    /api/v1/admin/stores/{id}/bank-account
# Future only: POST /api/v1/payments/webhooks/{provider}
GET    /api/v1/admin/orders
PUT    /api/v1/admin/menus/{id}
```

Determine the store context explicitly (e.g. domain, route, or verified membership), not through untrusted query parameters.
## 9. Hosting and infrastructure standards

Production is a shared hosting account, not a Docker host (see the decision in
section 2). Docker is a local development tool and builds nothing that is deployed.

### What runs where
- **API**: the account's PHP 8.4 under LiteSpeed. Expose `/health/live` and `/health/ready`.
- **Queue**: `queue:work --stop-when-empty --max-time=55 --tries=3` from cron, once a minute, under `flock` so a slow minute cannot stack workers. No Horizon, no daemon.
- **Scheduler**: `schedule:run` from cron, once a minute, **exactly one entry**.
- **Customer web, admin web**: static exports served as plain files. No Node process runs in production, which holds only while neither app has middleware, route handlers or server actions.
- **Database**: the account's MariaDB 10.6, reachable on `localhost` only.
- **Cache, session, queue transport**: the account's Redis, over a per-account unix socket.
- **Local development**: `infra/compose.yaml` runs MariaDB and Redis at the host's versions, plus a PHP 8.4 toolbox image for artisan and the checks.

### Document root and secrets
- The application lives **outside any document root**. The API's document root holds only a `.htaccess` and an `index.php` that resolve the current release through a symlink, so no rewrite mistake can serve `.env` or `vendor/`.
- `.env` lives in `shared/` on the account and is never part of a release. Commit `.env.example`, never real credentials.
- Security headers and rewrite rules are committed as `infra/deploy/api.htaccess` and `infra/deploy/web.htaccess`; there is no gateway to put them in.
- Do not expose the database or Redis beyond the account. Neither has a public port, and neither is ours to configure — the panel owns them.

### Build and deploy
- A release is a git checkout plus `composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader`, switched into place by moving the `current` symlink. `infra/deploy/deploy.sh` does this over SSH.
- Run migrations as an **explicit, reviewed step**, never as part of a release or of serving a request. `deploy.sh` skips them unless `--with-migrations` is passed.
- A rollback re-points the symlink; it does **not** undo a migration, so every migration stays compatible with the release before it.
- `php artisan queue:restart` after a switch, so a worker mid-minute does not finish on the old release.
- Pin compatible PHP, Composer and Node versions; scan both Composer and npm dependencies.
- Keep the last few releases on the account so a rollback needs no network.

### CI/CD
PR: Laravel Pint → PHPStan/Larastan → Pest/PHPUnit unit/feature/integration tests against real MariaDB → frontend ESLint/TypeScript/build → Composer/npm security checks → local stack renders, toolbox image builds, deploy scripts parse.
There is no image to push and no staging environment on this account. Releases are cut from `main` with `deploy.sh`, after the checks above are green.
Back up MariaDB **off the account** (`infra/scripts/db-backup.sh --host`) and **test restores**; set retention for logs and backups.

## 10. Reliability and observability

- Correlation/request IDs across API, jobs and payment webhooks.
- JSON structured logs; no secrets, credentials, raw payment payloads, or unnecessary PII.
- Metrics: HTTP p95/error rate, DB pool, Redis, queue depth/age, order failures, payment mismatch, stock contention.
- No tracing backend on this account: the request id in the structured logs is the correlation handle. Error tracking via Sentry if configured.
- Use retry with exponential backoff and dead-letter handling for transient external failures.
- Initial performance goals (to validate under load): p95 read API < 300ms, p95 order-write API < 800ms, excluding external provider latency.
- Design for recoverability, not just happy-path success.

## 11. Future AI readiness (not MVP implementation)

- Product attributes should support structured ingredients, spice level, tags, descriptions, price and availability.
- Future tools: `get_today_menu`, `search_products`, `get_product_details`, `check_availability`, `recommend_combo`, `add_to_cart`, `get_cart`, `get_order_status`.
- AI calls authorized application services, not raw SQL or unrestricted internal endpoints.
- AI must not invent live price/stock/menu data; query authoritative APIs.
- User confirmation and normal backend validation are required before consequential actions; AI must never autonomously bypass payment/refund/authorization rules.
- No vector DB or RAG needed initially; add only when unstructured knowledge use cases justify it.

## 12. Coding, testing and review standards

- Backend: PHP strict types (`declare(strict_types=1)`), typed arguments/returns, enums/value objects where useful; frontend: TypeScript `strict: true`, avoid `any`, unsafe casts and magic constants.
- Small cohesive classes/functions; descriptive naming; use explicit interfaces at boundaries.
- Prefer clear code over unnecessary abstraction. Avoid overengineering and speculative features.
- Backend formatting/static analysis: Laravel Pint + PHPStan/Larastan; frontend: Prettier + ESLint + TypeScript; PSR-12/PSR-4 conventions, consistent naming.
- Tests: Pest or PHPUnit domain unit tests, application action tests, Laravel Feature/API tests, repository integration tests against MariaDB, payment adapter/contract tests; frontend E2E tests as needed. Do not rely on SQLite alone for the concurrency and constraint behaviour MariaDB actually enforces.
- Critical test scenarios: concurrent last-item purchase, price change during checkout, repeated create-order request, duplicate manual payment confirmation, incorrect/duplicate bank transfer, late payment, invalid order transition, unauthorized confirmation, cross-store bank-account access, stock reservation expiry. Test future webhooks when implemented.
- All code changes must include relevant tests and update OpenAPI, migrations, or docs where necessary.
- Security review: injection, broken object authorization, CSRF, XSS, SSRF on external integrations, secrets leakage, rate limiting.
- Follow RESTful semantics, backward-compatible API changes, and documented deprecations.

## 13. Claude Code execution workflow

When receiving an implementation task:
1. Read `CLAUDE.md`, relevant specs, and existing code; inspect actual dependency versions.
2. Clarify only material ambiguity; otherwise state assumptions.
3. Propose a short implementation plan with affected modules, DB changes, API contract, tests and deployment impact.
4. Implement the smallest complete vertical slice, following module boundaries.
5. Add/update unit, integration and E2E tests for affected behavior.
6. Run available Laravel Pint, PHPStan/Larastan, Pest/PHPUnit, frontend lint/typecheck/build, migration validation and Compose configuration checks.
7. Review security, performance, concurrency, failure modes and store isolation.
8. Report changed files, commands run, verification results, outstanding risks and next steps.

Never claim a command/test/deploy succeeded unless it actually ran and passed. Do not silently change architecture, add new major infrastructure, or perform destructive DB operations. Request explicit approval for production deploys, destructive migrations, credential changes, and external payments.

### Tracked tasks and agent roles

The eight steps above are the method. For work worth tracking, they are carried
out through the workflow in [`docs/workflow/README.md`](docs/workflow/README.md),
which adds a record and independent review:

```
/task  →  /plan  →  [Tech Lead approves]  →  /implement  →  /test
       →  /review  →  /fix ⟲  →  /pr  →  [Tech Lead merges]
```

- Every tracked task has a record in `.claude/tasks/SCP-NNN.md` — what was
  asked for, approved, tested, found in review, and knowingly left out. Commit
  messages are not the task history.
- Review is done by agents that hold only `Read`, `Glob` and `Grep`, so
  step 7 is not performed by whoever wrote the code. With no `Write`, `Edit`
  or `Bash` they have no way to change a file at all, which makes this a
  boundary rather than an instruction. The cost is that they cannot run the
  code either: the calling session runs the probes they ask for and sends back
  the output, and `docs/workflow/README.md` says what that costs.
- `qa-engineer` is the exception and stays one knowingly: it must execute the
  suites, so it keeps `Bash`, and its independence rests on the agent rather
  than on the tool list.
- Two transitions are human-only: `PLANNED → APPROVED` and
  `READY_FOR_PR → DONE`.
- `.claude/hooks/` refuses the operations the paragraph above calls out —
  destructive migrations, force pushes, production stack commands, writes to
  `.env`, committing a credential — rather than relying on remembering.

Not every change needs this. A typo fix is a commit. The ledger is for work
whose rationale someone will want in six months.

### Branching

One feature, one branch, cut from `main`:

1. **Before starting**, fetch and branch from an up-to-date `main` — never from another feature branch. `git fetch origin && git switch -c feat/SCP-<id>-<slug> origin/main`. Stacking features means reviewing one change forces reviewing the one underneath it, and a revert takes both.
2. **Keep it synced**: merge `main` into the branch whenever `main` moves, and always before opening a pull request. `git fetch origin && git merge origin/main`. Merge rather than rebase, so a pushed branch never has to be force-pushed and review comments stay anchored to the commits they were written on.
3. **Resolve conflicts on the branch**, never on `main`, and re-run the checks in step 6 above afterwards: a clean textual merge is not a passing build.
4. **One feature per pull request.** An unrelated fix found along the way goes in its own commit with its own message, and in its own branch when it is more than a line or two.
5. If the work genuinely needs a feature that is not in `main` yet, say so and ask before branching from the branch that holds it — that is the one case where the rule bends, and it should be a deliberate decision rather than a habit.

## 14. Immediate milestone: Phase 01 — Foundation

Build only:
- Git monorepo with Next.js customer/admin workspaces (pnpm + Turborepo) and Laravel API (Composer).
- Local development stack: MariaDB and Redis at the host's versions, plus a PHP 8.4 toolbox image; the deploy script, cron entries and document-root files under `infra/deploy/`.
- MariaDB, Redis, Eloquent connection and initial Laravel migration; avoid SQLite for critical DB integration tests.
- Sanctum baseline, store-scoped authorization conventions, OpenAPI `/api/v1`, `/health/live`, `/health/ready`.
- Laravel Pint, PHPStan/Larastan, Pest/PHPUnit, frontend ESLint/Prettier/TypeScript, GitHub Actions baseline.
- `.env.example`, README setup instructions, reproducible local boot and safe `php artisan migrate` workflow.

**Definition of done:** A new developer can clone, configure `.env`, start the local stack with `./infra/scripts/bootstrap-dev.sh`, run Laravel migrations, access health/OpenAPI endpoints, and run PHP/frontend lint/static analysis/tests successfully. No AI service or speculative business features in this milestone.

## 15. Open decisions to confirm before implementing affected features

- Single-store launch vs multi-store operation and future SaaS tenancy model.
- Fulfillment modes: pickup, delivery, dine-in QR; delivery logistics provider.
- MVP payment methods are FIXED: CASH and BANK_TRANSFER with dynamic VietQR + manual staff confirmation. Still confirm bank account details, expiry window, cash collection point, and exception/refund policy; automatic reconciliation is deferred.
- Guest checkout identity/OTP policy and notification provider.
- Product stock vs ingredient-level stock, tax/fee rules, preorder cutoffs.
- Production hosting (single VPS vs managed database/Redis/storage), domains and SSL.

When these decisions are unknown, keep implementations configurable and do not invent business policy.

## 16. Laravel implementation rules and commerce extensibility

- Treat Laravel as an HTTP/queue/framework adapter, not as the domain model. Keep Domain and Application independent from Eloquent and Facades where feasible; map Eloquent persistence models to domain objects/DTOs at module boundaries.
- Register module bindings via service providers and Composer PSR-4 autoloading; route grouping and policies must follow the pinned Laravel version. Prefer constructor dependency injection and interfaces at real architectural seams, not interfaces for every trivial class.
- Use `DB::transaction()` for checkout, stock reservation, order/payment transitions and outbox writes. Use `lockForUpdate()` or conditional SQL updates to prevent overselling; add appropriate database uniqueness and CHECK constraints.
- Use Laravel Queues with Redis and idempotent jobs; the queue is drained by cron, not by a supervisor, so jobs must tolerate a delay of about a minute. Dispatch via transactional outbox for operations that must not be lost; do not assume `afterCommit()` alone is a durable outbox.
- Use Sanctum appropriately for first-party SPA/cookie authentication, with CSRF, stateful domains, CORS, secure cookies and store-scoped Policies/Gates. Guest order lookup requires a separate secure token/access strategy.
- Use Laravel Scheduler for expiring stock reservations, payment timeout handling and periodic reconciliation tasks; only one scheduler coordinator per deployment.
- Realtime is out of scope: the hosting account runs no WebSocket process. Clients recover state via REST. Revisiting this means revisiting the hosting decision in section 2 first.
- OpenAPI documentation may use a compatible Laravel package or generated specification; choose and pin one after evaluating maintenance and compatibility.
- Keep generic commerce concepts (`Product`, `Variant`, `Price`, `Inventory`, `Cart`, `Order`, `Payment`) in core modules. Food-specific `Menu`, `Modifiers`, `Kitchen`, `DailyPortions` are extensions. Other retail goods must be possible without a food menu or kitchen ticket. Appointment-based services require a future dedicated Booking module.
- The existing `docs/database/DATABASE_SPEC.md`, if present, is a design reference; migrate any Prisma-specific directions to Eloquent/Laravel migrations and reconcile schema differences before implementation. Do not silently generate `schema.prisma`.
- Payment MVP remains CASH and BANK_TRANSFER with dynamic VietQR and manual staff verification. Dynamic QR generation does not confirm settlement; future bank transaction webhooks/reconciliation are out of scope until approved.
