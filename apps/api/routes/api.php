<?php

declare(strict_types=1);

use App\Modules\Catalog\Presentation\Http\Controller\AdminModifierGroupController;
use App\Modules\Catalog\Presentation\Http\Controller\AdminProductController;
use App\Modules\Catalog\Presentation\Http\Controller\ProductImageController;
use App\Modules\Finance\Presentation\Http\Controller\AdminExpenseController;
use App\Modules\Identity\Presentation\Http\Controller\ProfileController;
use App\Modules\Identity\Presentation\Http\Controller\RegistrationController;
use App\Modules\Identity\Presentation\Http\Controller\SessionController;
use App\Modules\Inventory\Presentation\Http\Controller\AdminIngredientController;
use App\Modules\Inventory\Presentation\Http\Controller\AdminPurchaseReceiptController;
use App\Modules\Inventory\Presentation\Http\Controller\AdminStockController;
use App\Modules\Loyalty\Presentation\Http\Controller\AdminLoyaltyController;
use App\Modules\Loyalty\Presentation\Http\Controller\AdminRewardController;
use App\Modules\Loyalty\Presentation\Http\Controller\CustomerLoyaltyController;
use App\Modules\Menu\Presentation\Http\Controller\AdminMenuController;
use App\Modules\Menu\Presentation\Http\Controller\AdminMenuItemController;
use App\Modules\Menu\Presentation\Http\Controller\PublicMenuController;
use App\Modules\Notification\Presentation\Http\Controller\PushController;
use App\Modules\Order\Presentation\Http\Controller\AdminCustomerController;
use App\Modules\Order\Presentation\Http\Controller\AdminOrderController;
use App\Modules\Order\Presentation\Http\Controller\CustomerOrderController;
use App\Modules\Order\Presentation\Http\Controller\OrderQuoteController;
use App\Modules\Payment\Presentation\Http\Controller\AdminPaymentController;
use App\Modules\Payment\Presentation\Http\Controller\AdminStorePaymentSettingsController;
use App\Modules\Payment\Presentation\Http\Controller\PublicPaymentMethodController;
use App\Modules\Pricing\Presentation\Http\Controller\AdminCouponController;
use App\Modules\Pricing\Presentation\Http\Controller\PublicCouponController;
use App\Modules\Reporting\Presentation\Http\Controller\AdminReportController;
use App\Modules\Store\Presentation\Http\Controller\AdminStoreContextController;
use App\Modules\Store\Presentation\Http\Controller\AdminStoreProfileController;
use App\Modules\Store\Presentation\Http\Controller\PublicStoreController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Versioned business API. The api/v1 prefix is applied in bootstrap/app.php.
 *
 * Built so far: the metadata endpoints, the session endpoints (including
 * customer self-registration by phone), a signed-in customer's own profile/
 * password/loyalty-standing endpoints, the public today's-menu endpoint that
 * drives the customer storefront's home screen, checkout (`POST /orders` and
 * the two reads after it - see CustomerOrderController), and the admin
 * catalog, menu, order, discount-code and payment endpoints that drive the
 * operations dashboard. The rest of CLAUDE.md section 8 arrives with its
 * module:
 *
 *   GET    /stores/{id}                        Store
 *   GET    /products, /products/{id}           Catalog (public)
 *   POST   /carts, /carts/{id}/items           Cart
 *
 * `POST /orders` does not reference a cart: no Cart module exists yet, so it
 * takes line items directly - see CreateOrder's own doc comment for why that
 * is the smallest complete slice rather than a cart-id placeholder.
 *
 * Admin routes are store-scoped. The convention, enforced by middleware, is:
 *
 *   Route::put('/admin/stores/{store}/bank-account', ...)
 *       ->middleware(['auth:sanctum', 'store.resolve', 'store.can:payment.bank-account.manage']);
 *
 * store.resolve decides WHICH store from trusted sources only, and store.can
 * checks that this user holds the permission IN that store. Both, every time:
 * dropping either one is a privilege-escalation bug.
 */

Route::get('/', static fn (Request $request): array => [
    'name' => config('app.name'),
    'api_version' => 'v1',
    'request_id' => $request->attributes->get('request_id'),
])->name('api.index');

Route::get('/me', [SessionController::class, 'me'])
    ->middleware('auth:sanctum')
    ->name('api.me');

// Public: answers `{"user": null}` to a guest instead of refusing.
Route::get('/session', [SessionController::class, 'current'])
    ->name('api.session');

/*
 * Web Push. `config` says whether the server can send at all; turning a
 * device off needs only its own unguessable endpoint. Registering is done
 * where the right to be told is checked: per order below, per store under
 * /admin.
 */
Route::get('/push/config', [PushController::class, 'config'])
    ->name('api.push.config');

Route::post('/push/unsubscribe', [PushController::class, 'forget'])
    ->middleware('throttle:commerce-write')
    ->name('api.push.unsubscribe');

/*
 * Session lifecycle for the first-party web apps (cookie authentication).
 * Rate limited per credential and per IP by the `login` limiter.
 */
Route::post('/auth/login', [SessionController::class, 'login'])
    ->middleware('throttle:login')
    ->name('api.auth.login');

Route::post('/auth/logout', [SessionController::class, 'logout'])
    ->middleware('auth:sanctum')
    ->name('api.auth.logout');

/*
 * Customer self-registration by phone number (CLAUDE.md section 5: staff
 * accounts are provisioned by an admin, never self-service). Signs the new
 * account straight in, so it is rate limited by its own `register` limiter
 * rather than `login`'s.
 */
Route::post('/auth/register', [RegistrationController::class, 'register'])
    ->middleware('throttle:register')
    ->name('api.auth.register');

/*
 * A signed-in customer's own profile, password and loyalty standing. Scoped
 * to the caller by the session alone - never by an id in the URL or payload.
 */
Route::get('/customer/profile', [ProfileController::class, 'show'])
    ->middleware('auth:sanctum')
    ->name('api.customer.profile.show');

Route::put('/customer/profile', [ProfileController::class, 'update'])
    ->middleware('auth:sanctum')
    ->name('api.customer.profile.update');

Route::put('/customer/password', [ProfileController::class, 'changePassword'])
    ->middleware('auth:sanctum')
    ->name('api.customer.password.update');

Route::get('/customer/loyalty', [CustomerLoyaltyController::class, 'show'])
    ->middleware(['auth:sanctum', 'store.resolve'])
    ->name('api.customer.loyalty.show');

/*
 * A signed-in customer's own order history. auth:sanctum here, unlike the
 * /orders routes below: a guest has no durable identity to list by, only
 * the one-time token for the single order they just placed.
 */
Route::get('/customer/orders', [CustomerOrderController::class, 'mine'])
    ->middleware(['auth:sanctum', 'store.resolve'])
    ->name('api.customer.orders.index');

/*
 * Operations dashboard: catalog master data and menus.
 *
 * Every route carries all three guards. store.resolve takes the store from the
 * host or the route - never from a query parameter - and store.can checks the
 * permission IN that store. The controllers then authorize the OBJECT through a
 * policy, which is the check that catches an id from another store arriving on
 * a route the caller may otherwise use.
 */
/*
 * Uploaded product photography, served to anyone: it is what a storefront
 * shows. The file name is a random UUID, and both parameters are constrained
 * below, so nothing here can be enumerated or walked.
 */
Route::get('/media/products/{store}/{file}', [ProductImageController::class, 'show'])
    ->whereUuid('store')
    ->where('file', '[0-9a-f-]{36}\.(jpg|png|webp)')
    ->name('api.media.product-image');

/*
 * The customer storefront's home screen: today's menu, grouped by category.
 * Public on purpose - a menu is what a shop puts in its window - so this
 * carries `store.resolve` alone, never `auth:sanctum` or `store.can`.
 */
Route::get('/menus/today', [PublicMenuController::class, 'today'])
    ->middleware('store.resolve')
    ->name('api.menus.today');

/*
 * Who the shop is and how to reach it: name, phone, email, address and the
 * social accounts it answers on. Public for the same reason the menu is -
 * these are the details a shop paints on its own window - so `store.resolve`
 * alone, never `auth:sanctum`.
 *
 * `/store`, not the designed `/stores/{id}`: the storefront never learns a
 * store id, and section 8 requires the store context to come from a trusted
 * source rather than a parameter. See PublicStoreController's own note.
 */
Route::get('/store', [PublicStoreController::class, 'show'])
    ->middleware('store.resolve')
    ->name('api.store.show');

/*
 * This store's accepted payment methods - public, so the checkout screen can
 * show (and explain) its choices before anyone signs in.
 */
Route::get('/payment-methods', [PublicPaymentMethodController::class, 'index'])
    ->middleware('store.resolve')
    ->name('api.payment-methods.index');

/*
 * The discount codes this store advertises - public, because an advertised
 * code is a sign in the window. Only codes an operator deliberately marked
 * public and that work right now appear; everything else, including every
 * code created before the flag existed, stays out.
 *
 * Reading this list is not applying a code: what one takes off a particular
 * basket is still `POST /orders/quote`, and the order transaction checks it
 * again with the row locked.
 */
Route::get('/coupons', [PublicCouponController::class, 'index'])
    ->middleware('store.resolve')
    ->name('api.coupons.index');

/*
 * Checkout, and the two reads a customer needs afterwards. Reachable by a
 * guest or a signed-in customer alike - never auth:sanctum - see
 * CustomerOrderController's own doc comment for how each is authorized.
 * Idempotency-Key is required on creation (CLAUDE.md section 6): a retried
 * submit must never place the same order twice.
 */
Route::post('/orders', [CustomerOrderController::class, 'store'])
    ->middleware(['store.resolve', 'idempotent:order.create', 'throttle:commerce-write'])
    ->name('api.orders.create');

// Limited per caller so codes cannot be guessed in bulk.
Route::post('/orders/quote', [OrderQuoteController::class, 'store'])
    ->middleware(['store.resolve', 'throttle:coupon-quote'])
    ->name('api.orders.quote');

Route::get('/orders/{order}', [CustomerOrderController::class, 'show'])
    ->whereUuid('order')
    ->middleware('store.resolve')
    ->name('api.orders.show');

Route::get('/orders/{order}/payment', [CustomerOrderController::class, 'payment'])
    ->whereUuid('order')
    ->middleware('store.resolve')
    ->name('api.orders.payment');

/*
 * Self-service cancel, allowed only before PREPARING (CancelOrder's own doc
 * comment). No idempotency key: a retried cancel on an already-cancelled
 * order simply answers the same 409 a staff transition does.
 */
Route::post('/orders/{order}/cancel', [CustomerOrderController::class, 'cancel'])
    ->whereUuid('order')
    ->middleware(['store.resolve', 'throttle:commerce-write'])
    ->name('api.orders.cancel');

/*
 * "I have transferred", with an optional receipt photo. A notification only
 * - see CustomerOrderController::reportTransfer() and CLAUDE.md section 6
 * (decision dated 2026-11-24): nothing here can mark a payment PAID.
 */
Route::post('/orders/{order}/payment/report-transfer', [CustomerOrderController::class, 'reportTransfer'])
    ->whereUuid('order')
    ->middleware(['store.resolve', 'throttle:commerce-write'])
    ->name('api.orders.payment.report-transfer');

Route::post('/orders/{order}/push-subscription', [CustomerOrderController::class, 'subscribePush'])
    ->whereUuid('order')
    ->middleware(['store.resolve', 'throttle:commerce-write'])
    ->name('api.orders.push-subscription');

Route::middleware(['auth:sanctum', 'store.resolve'])
    ->prefix('admin')
    ->name('api.admin.')
    ->group(static function (): void {
        // Which store this session is scoped to - no permission beyond
        // authentication, since every screen already discloses it just by
        // what it shows. Lets the dashboard build the two payment-settings
        // URLs below without an operator ever typing a store id.
        Route::get('/store', [AdminStoreContextController::class, 'show'])
            ->name('store.show');

        /*
         * The shop's contact details - phone, email, address, social links.
         * Anyone on staff may read what the storefront already shows to the
         * public; only `store.update` (owner, super admin) may change it,
         * because which Zalo account is "the shop" is the owner's call.
         */
        Route::get('/store/profile', [AdminStoreProfileController::class, 'show'])
            ->middleware('store.can:store.read')
            ->name('store.profile.show');

        Route::put('/store/profile', [AdminStoreProfileController::class, 'update'])
            ->middleware(['store.can:store.update', 'throttle:commerce-write'])
            ->name('store.profile.update');

        // Before /products/{product}, or the literal path would be read as a
        // product id - and refused, since that id is not a UUID.
        Route::post('/products/images', [ProductImageController::class, 'store'])
            ->middleware('store.can:catalog.manage')
            ->name('products.images.store');

        Route::get('/products', [AdminProductController::class, 'index'])
            ->middleware('store.can:catalog.read')
            ->name('products.index');

        Route::post('/products', [AdminProductController::class, 'store'])
            ->middleware('store.can:catalog.manage')
            ->name('products.store');

        Route::put('/products/{product}', [AdminProductController::class, 'update'])
            ->middleware('store.can:catalog.manage')
            ->whereUuid('product')
            ->name('products.update');

        /*
         * Modifier groups ("topping"): catalog master data, so the same
         * permissions as products rather than a pair of their own. A group
         * is attached to a dish through the product endpoints above, which
         * is why there is no attach/detach route here.
         *
         * No DELETE: removing a group means archiving it (status), because
         * `order_item_modifiers` references it and a receipt has to stay
         * readable (CLAUDE.md section 7).
         */
        Route::get('/modifier-groups', [AdminModifierGroupController::class, 'index'])
            ->middleware('store.can:catalog.read')
            ->name('modifier-groups.index');

        Route::post('/modifier-groups', [AdminModifierGroupController::class, 'store'])
            ->middleware('store.can:catalog.manage')
            ->name('modifier-groups.store');

        Route::put('/modifier-groups/{modifierGroup}', [AdminModifierGroupController::class, 'update'])
            ->middleware('store.can:catalog.manage')
            ->whereUuid('modifierGroup')
            ->name('modifier-groups.update');

        Route::get('/menus', [AdminMenuController::class, 'index'])
            ->middleware('store.can:menu.read')
            ->name('menus.index');

        Route::get('/menus/{menu}', [AdminMenuController::class, 'show'])
            ->middleware('store.can:menu.read')
            ->whereUuid('menu')
            ->name('menus.show');

        Route::put('/menus/{menu}', [AdminMenuController::class, 'update'])
            ->middleware('store.can:menu.manage')
            ->whereUuid('menu')
            ->name('menus.update');

        /*
         * The morning prep sheet, for the whole menu at once.
         *
         * Declared before the {menuItem} routes so the literal path is not
         * read as an id - it would be refused anyway, since that id must be a
         * UUID, but the order is what makes the intent obvious.
         */
        Route::put('/menu-items/daily-portions', [AdminMenuItemController::class, 'dailyPortions'])
            ->middleware('store.can:menu.manage|kitchen.operate')
            ->name('menu-items.daily-portions');

        // Either grant is enough here: marking an item sold out is the
        // most-used action in a working kitchen and must not need a manager.
        Route::put('/menu-items/{menuItem}/availability', [AdminMenuItemController::class, 'update'])
            ->middleware('store.can:menu.manage|kitchen.operate')
            ->whereUuid('menuItem')
            ->name('menu-items.availability');

        /*
         * The operations queue.
         *
         * The transition route admits either grant, because a cook has to be
         * able to move an order to PREPARING and READY without a manager. Which
         * moves a cook may actually make is decided by the policy, not by the
         * route: `kitchen.operate` alone cannot complete or cancel an order.
         */
        // A device that wants to hear about this store's orders; the same
        // grant as reading the queue, checked again before anything is sent.
        Route::post('/push-subscription', [PushController::class, 'storeStaff'])
            ->middleware(['store.can:order.read', 'throttle:commerce-write'])
            ->name('push-subscription.store');

        Route::get('/orders', [AdminOrderController::class, 'index'])
            ->middleware('store.can:order.read')
            ->name('orders.index');

        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])
            ->middleware('store.can:order.read')
            ->whereUuid('order')
            ->name('orders.show');

        Route::post('/orders/{order}/status', [AdminOrderController::class, 'transition'])
            ->middleware(['store.can:order.transition|kitchen.operate', 'throttle:commerce-write'])
            ->whereUuid('order')
            ->name('orders.status');

        /*
         * The same move for a set of orders the operator ticked on the list.
         *
         * Its own route rather than a flag on the one above, because the
         * reason it exists is the write rate limit: twenty confirmations in a
         * row is twenty writes and the limit is twenty a minute. The guard is
         * identical - every order is authorized and moved one at a time
         * inside, so a cook can no more complete an order in a batch than
         * alone. Never matched by the route above: `status` is not a UUID.
         */
        Route::post('/orders/status', [AdminOrderController::class, 'bulkTransition'])
            ->middleware(['store.can:order.transition|kitchen.operate', 'throttle:commerce-write'])
            ->name('orders.bulk-status');

        /*
         * The guest-customer directory: orders grouped by contact phone.
         * Same `order.read` grant as the queue above - there is no dedicated
         * Customer module yet to give this a permission of its own.
         */
        Route::get('/customers', [AdminCustomerController::class, 'index'])
            ->middleware('store.can:order.read')
            ->name('customers.index');

        /*
         * Discount codes.
         *
         * A coupon is money the shop gives away, so reading and writing are
         * separate grants and neither is a cashier's: promotion.manage sits
         * with the owner and the manager (see RolePermissionSeeder).
         */
        /*
         * Ingredients, goods receiving and the stock ledger.
         *
         * Reading what is on the shelf is 'inventory.read', which the kitchen
         * already has: staff need to see stock to cook. Seeing what it COST
         * is 'inventory.cost.read', which the kitchen deliberately does not
         * have - KITCHEN_STAFF is defined in the seeder as having no pricing
         * access, and an ingredient cost is pricing (see IngredientPolicy).
         */
        Route::get('/units', [AdminIngredientController::class, 'units'])
            ->middleware('store.can:inventory.read')
            ->name('units.index');

        Route::get('/ingredients', [AdminIngredientController::class, 'index'])
            ->middleware('store.can:inventory.read')
            ->name('ingredients.index');

        Route::post('/ingredients', [AdminIngredientController::class, 'store'])
            ->middleware('store.can:inventory.manage')
            ->name('ingredients.store');

        Route::put('/ingredients/{ingredient}', [AdminIngredientController::class, 'update'])
            ->middleware('store.can:inventory.manage')
            ->whereUuid('ingredient')
            ->name('ingredients.update');

        Route::get('/stock/balances', [AdminStockController::class, 'balances'])
            ->middleware('store.can:inventory.read')
            ->name('stock.balances');

        Route::get('/stock/movements', [AdminStockController::class, 'movements'])
            ->middleware('store.can:inventory.read')
            ->name('stock.movements');

        /*
         * A receipt is money the shop spent, so reading one needs cost
         * access, not merely stock access.
         *
         * Posting is idempotent and rate-limited for the same reason
         * confirming a payment is: it is the write that money depends on, and
         * a retried request must replay its first outcome rather than count a
         * delivery twice.
         */
        Route::get('/purchase-receipts', [AdminPurchaseReceiptController::class, 'index'])
            ->middleware('store.can:inventory.cost.read')
            ->name('purchase-receipts.index');

        Route::get('/purchase-receipts/{receipt}', [AdminPurchaseReceiptController::class, 'show'])
            ->middleware('store.can:inventory.cost.read')
            ->whereUuid('receipt')
            ->name('purchase-receipts.show');

        Route::post('/purchase-receipts', [AdminPurchaseReceiptController::class, 'store'])
            ->middleware(['store.can:inventory.manage', 'throttle:commerce-write'])
            ->name('purchase-receipts.store');

        Route::post('/purchase-receipts/{receipt}/post', [AdminPurchaseReceiptController::class, 'post'])
            ->middleware(['store.can:inventory.manage', 'idempotent:inventory.receipt.post', 'throttle:commerce-write'])
            ->whereUuid('receipt')
            ->name('purchase-receipts.post');

        /*
         * The spending book, and the profit report it feeds.
         *
         * `finance.read` and `finance.manage` reach the owner and the manager
         * only: what a shop pays in rent and wages is not counter information,
         * and KITCHEN_STAFF has no pricing access at all (see the seeder).
         *
         * Ingredient purchases are NOT recorded here - they are already stock,
         * and stock is already an order line's cost when a dish sells.
         * Recording them twice is the one mistake this screen can make, which
         * is why both the API docs and the screen itself say so.
         */
        Route::get('/expenses', [AdminExpenseController::class, 'index'])
            ->middleware('store.can:finance.read')
            ->name('expenses.index');

        Route::post('/expenses', [AdminExpenseController::class, 'store'])
            ->middleware(['store.can:finance.manage', 'throttle:commerce-write'])
            ->name('expenses.store');

        Route::put('/expenses/{expense}', [AdminExpenseController::class, 'update'])
            ->middleware(['store.can:finance.manage', 'throttle:commerce-write'])
            ->whereUuid('expense')
            ->name('expenses.update');

        Route::delete('/expenses/{expense}', [AdminExpenseController::class, 'destroy'])
            ->middleware(['store.can:finance.manage', 'throttle:commerce-write'])
            ->whereUuid('expense')
            ->name('expenses.destroy');

        Route::get('/expense-categories', [AdminExpenseController::class, 'categories'])
            ->middleware('store.can:finance.read')
            ->name('expense-categories.index');

        Route::post('/expense-categories', [AdminExpenseController::class, 'storeCategory'])
            ->middleware(['store.can:finance.manage', 'throttle:commerce-write'])
            ->name('expense-categories.store');

        Route::put('/expense-categories/{category}', [AdminExpenseController::class, 'updateCategory'])
            ->middleware(['store.can:finance.manage', 'throttle:commerce-write'])
            ->whereUuid('category')
            ->name('expense-categories.update');

        /*
         * Lãi hay lỗ for one window: revenue, cost of goods sold, operating
         * costs and what is left. Composed from three modules' exported read
         * models and nothing of its own - see ComposeProfitReport.
         */
        Route::get('/reports/profit', [AdminReportController::class, 'profit'])
            ->middleware('store.can:report.read')
            ->name('reports.profit');

        Route::get('/coupons', [AdminCouponController::class, 'index'])
            ->middleware('store.can:promotion.read')
            ->name('coupons.index');

        Route::post('/coupons', [AdminCouponController::class, 'store'])
            ->middleware('store.can:promotion.manage')
            ->name('coupons.store');

        Route::put('/coupons/{coupon}', [AdminCouponController::class, 'update'])
            ->middleware('store.can:promotion.manage')
            ->whereUuid('coupon')
            ->name('coupons.update');

        /*
         * The reconciliation queue: manual verification of cash and bank
         * transfers, exactly as CLAUDE.md section 6 fixes the MVP settlement
         * flow. Confirming is the only way a payment becomes PAID, so it is
         * both idempotent (a retried request replays its first outcome, never
         * a second confirmation) and rate-limited the same as every other
         * write that settles money.
         */
        Route::get('/payments', [AdminPaymentController::class, 'index'])
            ->middleware('store.can:payment.read')
            ->name('payments.index');

        Route::get('/payments/{payment}', [AdminPaymentController::class, 'show'])
            ->middleware('store.can:payment.read')
            ->whereUuid('payment')
            ->name('payments.show');

        Route::get('/payments/{payment}/receipt', [AdminPaymentController::class, 'receipt'])
            ->middleware('store.can:payment.read')
            ->whereUuid('payment')
            ->name('payments.receipt');

        Route::post('/payments/{payment}/confirm', [AdminPaymentController::class, 'confirm'])
            ->middleware(['store.can:payment.confirm', 'idempotent:payment.confirm', 'throttle:commerce-write'])
            ->whereUuid('payment')
            ->name('payments.confirm');

        Route::post('/payments/{payment}/flag', [AdminPaymentController::class, 'flag'])
            ->middleware(['store.can:payment.confirm', 'throttle:commerce-write'])
            ->whereUuid('payment')
            ->name('payments.flag');

        Route::post('/payments/{payment}/regenerate-qr', [AdminPaymentController::class, 'regenerateQr'])
            ->middleware(['store.can:payment.confirm', 'throttle:commerce-write'])
            ->whereUuid('payment')
            ->name('payments.regenerate-qr');

        // Static reference data for the bank-account form's picker - not
        // store-scoped data itself, gated the same as that form because it
        // exists only to serve it.
        Route::get('/known-banks', [AdminStorePaymentSettingsController::class, 'showKnownBanks'])
            ->middleware('store.can:payment.bank-account.manage')
            ->name('known-banks.show');

        /*
         * Store-level payment configuration. `{store}` is an explicit route
         * parameter here (every other admin route above resolves its store
         * from the host or the single-store default) because these settings
         * are the one place CLAUDE.md's own example names a store id in the
         * path - see the file header note.
         */
        Route::get('/stores/{store}/bank-account', [AdminStorePaymentSettingsController::class, 'showBankAccount'])
            ->middleware('store.can:payment.bank-account.manage')
            ->name('stores.bank-account.show');

        Route::put('/stores/{store}/bank-account', [AdminStorePaymentSettingsController::class, 'updateBankAccount'])
            ->middleware('store.can:payment.bank-account.manage')
            ->name('stores.bank-account.update');

        Route::get('/stores/{store}/payment-methods', [AdminStorePaymentSettingsController::class, 'showPaymentMethods'])
            ->middleware('store.can:store.update')
            ->name('stores.payment-methods.show');

        Route::put('/stores/{store}/payment-methods', [AdminStorePaymentSettingsController::class, 'updatePaymentMethods'])
            ->middleware('store.can:store.update')
            ->name('stores.payment-methods.update');

        /*
         * Loyalty: points earned on paid orders, spent on rewards.
         *
         * `loyalty.read` is everyday visibility, `loyalty.redeem` is spending
         * points at the counter and `loyalty.manage` is deciding the program
         * itself - the same three-way split promotion.* draws for discount
         * codes (see RolePermissionSeeder). A member is identified by phone,
         * not a route id, since there is no registered-account module yet
         * (CLAUDE.md section 5).
         */
        Route::get('/loyalty/summary', [AdminLoyaltyController::class, 'summary'])
            ->middleware('store.can:loyalty.read')
            ->name('loyalty.summary');

        Route::get('/loyalty/members', [AdminLoyaltyController::class, 'members'])
            ->middleware('store.can:loyalty.read')
            ->name('loyalty.members.index');

        Route::get('/loyalty/members/{phone}', [AdminLoyaltyController::class, 'show'])
            ->middleware('store.can:loyalty.read')
            ->where('phone', '[0-9+]{6,20}')
            ->name('loyalty.members.show');

        Route::post('/loyalty/members/{phone}/redeem', [AdminLoyaltyController::class, 'redeem'])
            ->middleware(['store.can:loyalty.redeem', 'throttle:commerce-write'])
            ->where('phone', '[0-9+]{6,20}')
            ->name('loyalty.members.redeem');

        Route::post('/loyalty/members/{phone}/adjust', [AdminLoyaltyController::class, 'adjust'])
            ->middleware(['store.can:loyalty.manage', 'throttle:commerce-write'])
            ->where('phone', '[0-9+]{6,20}')
            ->name('loyalty.members.adjust');

        Route::get('/loyalty/rewards', [AdminRewardController::class, 'index'])
            ->middleware('store.can:loyalty.read')
            ->name('loyalty.rewards.index');

        Route::post('/loyalty/rewards', [AdminRewardController::class, 'store'])
            ->middleware('store.can:loyalty.manage')
            ->name('loyalty.rewards.store');

        Route::put('/loyalty/rewards/{reward}', [AdminRewardController::class, 'update'])
            ->middleware('store.can:loyalty.manage')
            ->whereUuid('reward')
            ->name('loyalty.rewards.update');

        Route::get('/loyalty/settings', [AdminLoyaltyController::class, 'settings'])
            ->middleware('store.can:loyalty.read')
            ->name('loyalty.settings.show');

        Route::put('/loyalty/settings', [AdminLoyaltyController::class, 'updateSettings'])
            ->middleware('store.can:loyalty.manage')
            ->name('loyalty.settings.update');
    });
