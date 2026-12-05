<?php

declare(strict_types=1);

use App\Modules\Catalog\CatalogServiceProvider;
use App\Modules\Finance\FinanceServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Inventory\InventoryServiceProvider;
use App\Modules\Loyalty\LoyaltyServiceProvider;
use App\Modules\Menu\MenuServiceProvider;
use App\Modules\Notification\NotificationServiceProvider;
use App\Modules\Order\OrderServiceProvider;
use App\Modules\Payment\PaymentServiceProvider;
use App\Modules\Pricing\PricingServiceProvider;
use App\Modules\Reporting\ReportingServiceProvider;
use App\Modules\Store\StoreServiceProvider;
use App\Providers\AppServiceProvider;

/**
 * Module providers are listed explicitly rather than auto-discovered, so the
 * set of active modules is one readable list and load order is deterministic
 * (CLAUDE.md section 4).
 *
 * Remaining modules from CLAUDE.md section 5 - Cart, Fulfillment, Kitchen,
 * Customer, Audit - are added here as each milestone
 * implements them. They are deliberately not pre-registered as empty
 * scaffolds.
 *
 * Order matters: Menu binds nothing of Catalog's and Order binds nothing of
 * Payment's, but each resolves the other's exported read model at runtime, so
 * the module being read from is registered first. Reporting is last for the
 * same reason - it reads Order's, Finance's and Catalog's read models and
 * exports none of its own.
 */
return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    StoreServiceProvider::class,
    CatalogServiceProvider::class,
    InventoryServiceProvider::class,
    MenuServiceProvider::class,
    PaymentServiceProvider::class,
    OrderServiceProvider::class,
    PricingServiceProvider::class,
    LoyaltyServiceProvider::class,
    FinanceServiceProvider::class,
    ReportingServiceProvider::class,
    NotificationServiceProvider::class,
];
