# Open decisions

Business decisions that are not yet made. Until each one is answered, keep the
implementation **configurable** and do not invent policy
(`CLAUDE.md` §15, `docs/database/DATABASE_SPEC.md` §12).

Record the answer here with its date when it is decided, and link the
migration or module that implements it.

## Settled

| Decision                 | Answer                                                                                                                                                                              | Date       |
| ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------- |
| MVP payment methods      | `CASH` and `BANK_TRANSFER` only. Dynamic VietQR with manual staff confirmation. No gateways, no automatic bank reconciliation.                                                      | 2026-11-09 |
| Architecture             | Modular monolith, not microservices                                                                                                                                                 | 2026-11-09 |
| Default store timezone   | `Asia/Ho_Chi_Minh`, configurable per store                                                                                                                                          | 2026-11-09 |
| Currency representation  | Whole VND in `BIGINT`, decimal string over the wire                                                                                                                                 | 2026-11-09 |
| AI scope                 | Not in MVP. Keep business use cases callable without HTTP.                                                                                                                          | 2026-11-09 |
| Backend stack            | PHP 8.4 + Laravel 13, Eloquent, Laravel Queues drained by cron (no Horizon), Sanctum. Pinned in `apps/api/composer.lock`.                                                           | 2026-11-09 |
| Commerce scope           | Generic retail commerce is core; menus, modifiers, kitchen and daily portions are extensions. Bookings need a future module.                                                        | 2026-11-09 |
| OpenAPI generator        | `dedoc/scramble` — derives the document from Form Requests, Resources and types, so docs cannot drift from code. Pinned `^0.13.53` despite being pre-1.0; see `docs/api/README.md`. | 2026-11-09 |
| Test database            | Real MariaDB 10.6 for every integration and feature test. SQLite is not used at any level.                                                                                          | 2026-11-09 |
| Stock granularity        | **Ingredient-level with recipes is adopted**, reversing the earlier deferral below. Portion-level stays and stays authoritative — see the next row.                                 | 2026-11-30 |
| Stock authority          | `menu_items.available_quantity` (portions) is the hard limit on what may be sold. Ingredient stock is **advisory**: it warns, it never blocks, until recipe data is proven.         | 2026-11-30 |
| Stock enforcement        | Inventory **records, it does not block**. Ordering is never refused for want of ingredients, so `CreateOrder` is untouched; consumption is posted asynchronously from the outbox.   | 2026-11-30 |
| Unit cost representation | Unit costs are `NUMERIC(18,6)` and quantities `NUMERIC(18,4)`. Real money stays whole-đồng `BIGINT`, rounded once at the point it becomes money. A unit cost is a ratio, not money. | 2026-11-30 |
| Lots and expiry          | **Not in MVP.** No `inventory_lots`, no FEFO. Expiry is warned at ingredient level only. Revisit once the ledger carries real data.                                                 | 2026-11-30 |

## Open — blocks implementation of the named feature

### 1. Launch topology

Single store at launch, or multiple from day one? Is a SaaS tenancy model
intended later?
**Blocks:** store-context resolution strategy, catalog ownership.
**Interim:** the data model is multi-store already; store context resolves from
hostname/route plus verified membership.

### 2. Fulfillment modes

Pickup only, or pickup + delivery? Dine-in QR? If delivery, which logistics
provider, and how is the fee calculated?
**Blocks:** Fulfillment module, delivery fee in pricing, checkout UI.
**Interim:** `store_settings.pickup_enabled` / `delivery_enabled`, delivery off
by default.

### 3. Bank transfer specifics

Which bank account receives funds? What expiry window for an unpaid transfer?
Who is authorized to confirm, and what is the exception/refund policy for
underpayment, overpayment, wrong reference and late transfer?
**Blocks:** Payment module, reconciliation queue.
**Interim:** `BANK_TRANSFER_EXPIRY_MINUTES` and `TRANSFER_REFERENCE_PREFIX` are
configuration; manual confirmation is permission-gated and audited.

### 4. Cash collection point

Collected at pickup, or on delivery? May a cash order progress to `PREPARING`
before payment, and under whose confirmation policy?
**Blocks:** order state machine guards for cash orders.

### 5. Cash-order inventory policy

Reserve stock at placement, or consume immediately on confirmation? What is the
reservation timeout?
**Blocks:** Inventory module, order expiry worker.
**Interim:** recommendation is reserve at creation, consume at confirmation,
release on timely cancellation. `STOCK_RESERVATION_TTL_MINUTES` is configuration.

### 6. Scheduled orders and stock

Do future-dated orders reserve stock immediately, or only after a cutoff?
**Blocks:** preorder cutoffs, daily quota planning.

**Built 2026-12-07, pending the owner's confirmation** (`CLAUDE.md` §6, "Dishes
sold to order"): a dish is either sold off today's tray (`sale_mode = TODAY`,
counted in portions) or made to order (`PREORDER`, with
`preorder_lead_days` days of notice, no portion counts at all). So a
future-dated order reserves nothing, because the dish it is for was never on a
tray — which is the narrowest answer that needs no per-day capacity table. Two
policy choices came with it and are the ones to confirm or change: a basket may
not mix the two kinds, and a preorder basket must name a collection **day** in
the store's own calendar, no sooner than its notice allows.
Daily quota planning for preorders is still open: there is no per-day limit on
how many chả ốc a shop will accept for a given date.

### 7. Overlapping menus and overnight schedules

If two active menus list the same variant at different prices in the same time
window, which wins? How is a schedule crossing midnight represented?
**Blocks:** Menu availability resolution.

### 8. Stock granularity — ~~open~~ **settled 2026-11-30**

Portion-level per variant, or ingredient-level with recipes?

**Answer: both, with portions on top.** Ingredient-level stock and recipes are
adopted (`docs/specifications/inventory-costing-phase0.md`), but portions remain
the authority on what may be sold, and ingredient stock never blocks an order.
A wrong or missing recipe must not be able to stop the shop selling.

The three rows added to **Settled** on 2026-11-30 — stock authority, stock
enforcement and unit cost representation — are the operative form of this
answer. Decisions 5 and 6 below are narrowed by it: with no blocking, there is
nothing to reserve, so `STOCK_RESERVATION_TTL_MINUTES` is not needed yet.

### 9. Tax and fees

Is VAT shown separately, included in the price, or not applicable? Are there
service or packaging fees?
**Blocks:** Pricing module, order totals, receipt format.

### 10. Guest identity

Is phone OTP required for guest checkout, or is a name and phone enough? How
long does guest order access survive, and what is the data-retention policy?
**Blocks:** guest order token lifetime, Notification provider choice.
**Interim:** `store_settings.allow_guest_checkout`; orders are never addressable
by id alone.

### 11. Notification provider

Which email and SMS providers? Is SMS in scope at all for MVP?
**Blocks:** Notification adapters.
**Interim:** `NOTIFICATION_EMAIL_PROVIDER` / `NOTIFICATION_SMS_PROVIDER` default
to `none`.

### 12. Partial payments

May one order be settled by more than one payment? Recommendation for MVP: **no**.
**Blocks:** payment amount validation.

### 13. Production hosting — ANSWERED 2026-12-03

An OnePanel / CloudLinux shared hosting account: LiteSpeed, MariaDB 10.6.24,
PHP 8.4, Node 22, Redis over a per-account unix socket, 2 GB RAM, 2 CPU cores,
shared with two unrelated WordPress sites. See `CLAUDE.md` §2 and
[`infra/deploy/README.md`](../../infra/deploy/README.md).

Still open: which domains, and who manages TLS. The panel issues certificates,
so this is an operational question rather than an architectural one.

## How to use this file

If a task requires one of the open answers, say so and either ask or state the
assumption you are coding against — then put the assumption behind
configuration, not a hard-coded constant.
