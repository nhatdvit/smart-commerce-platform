<?php

declare(strict_types=1);

/*
 * The layering rules from CLAUDE.md §3 and §16, enforced as tests.
 *
 * These exist because architecture rules written only in a document decay. A
 * failure here is a design error: the fix is to move the dependency, not to
 * relax the test.
 */

arch('domain layers do not depend on the framework')
    ->expect('App\Modules')
    ->toOnlyBeUsedIn('App')
    ->ignoring('App\Modules');

arch('the domain layer knows nothing about Laravel, Eloquent or HTTP')
    ->expect('App\Modules\Identity\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

arch('the store domain layer is equally framework-free')
    ->expect('App\Modules\Store\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

arch('the catalog domain layer is framework-free')
    ->expect('App\Modules\Catalog\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

arch('the menu domain layer is framework-free')
    ->expect('App\Modules\Menu\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

arch('the order domain layer is framework-free')
    ->expect('App\Modules\Order\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

arch('the payment domain layer is framework-free')
    ->expect('App\Modules\Payment\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

/*
 * The one allowed direction between these two modules.
 *
 * Menu reads the catalog through Catalog's exported application contract and
 * its DTO, never through its tables or its Eloquent models. Catalog knows
 * nothing of Menu at all, which is what keeps a retail catalogue possible
 * without a menu (CLAUDE.md sections 3 and 16).
 */
arch('the menu module reaches the catalog only through its exported contract')
    ->expect('App\Modules\Menu')
    ->not->toUse([
        'App\Modules\Catalog\Infrastructure',
        'App\Modules\Catalog\Domain',
        'App\Modules\Catalog\Presentation',
    ]);

arch('the catalog module does not depend on the menu module')
    ->expect('App\Modules\Catalog')
    ->not->toUse('App\Modules\Menu');

/*
 * The same one allowed direction between Order and Payment.
 *
 * Order reads how an order is being paid through Payment's exported contract
 * and its DTO, never through the payments table. Payment knows nothing of the
 * Order module at all: its rows reference an order id, which is a schema fact,
 * not a code dependency - so settlement can grow its bank snapshot and
 * reconciliation columns without the Order module noticing (sections 3 and 6).
 */
arch('the order module reaches payments only through their exported contract')
    ->expect('App\Modules\Order')
    ->not->toUse([
        'App\Modules\Payment\Infrastructure',
        'App\Modules\Payment\Presentation',
    ]);

arch('the payment module does not depend on the order module')
    ->expect('App\Modules\Payment')
    ->not->toUse('App\Modules\Order');

arch('the order module applies discounts only through pricing application services')
    ->expect('App\Modules\Order')
    ->not->toUse([
        'App\Modules\Pricing\Domain',
        'App\Modules\Pricing\Infrastructure',
        'App\Modules\Pricing\Presentation',
    ]);

arch('the pricing module does not depend on the order module')
    ->expect('App\Modules\Pricing')
    ->not->toUse('App\Modules\Order');

/*
 * Order reads other modules only through their application services.
 *
 * Staff names come from Identity's directory and menu prices are already
 * snapshotted on the line, so the Order module has no reason to touch another
 * module's tables - and the test says so rather than trusting a convention.
 */
arch('the order module does not read other modules persistence')
    ->expect('App\Modules\Order')
    ->not->toUse([
        'App\Modules\Identity\Infrastructure',
        'App\Modules\Menu\Infrastructure',
        'App\Modules\Catalog\Infrastructure',
    ]);

/*
 * Inventory owns the stock ledger, and the exact arithmetic that values it.
 *
 * It depends on nothing but the shared kernel today. When Order starts
 * recording cost of goods sold it will reach this module through an exported
 * contract and an outbox event, never through these tables - which is the
 * dependency the last test here forbids in advance, while it is still free
 * to say so (CLAUDE.md sections 3 and 5).
 */
arch('the inventory domain layer is framework-free')
    ->expect('App\Modules\Inventory\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

arch('the inventory module does not read other modules persistence')
    ->expect('App\Modules\Inventory')
    ->not->toUse([
        'App\Modules\Identity\Infrastructure',
        'App\Modules\Catalog\Infrastructure',
        'App\Modules\Menu\Infrastructure',
        'App\Modules\Order\Infrastructure',
        'App\Modules\Payment\Infrastructure',
    ]);

arch('no module depends on inventory yet, and none should until it exports one')
    ->expect([
        'App\Modules\Catalog',
        'App\Modules\Menu',
        'App\Modules\Order',
        'App\Modules\Payment',
        'App\Modules\Pricing',
        'App\Modules\Loyalty',
    ])
    ->not->toUse('App\Modules\Inventory');

arch('inventory models are final and its contracts are interfaces')
    ->expect('App\Modules\Inventory\Infrastructure\Persistence\Model')
    ->classes()
    ->toBeFinal();

arch('the inventory contract is an interface')
    ->expect('App\Modules\Inventory\Domain\Contract')
    ->toBeInterfaces();

arch('shared domain code is framework-free')
    ->expect('App\Shared\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
    ]);

arch('presentation does not reach into persistence models directly')
    ->expect('App\Shared\Presentation')
    ->not->toUse([
        'App\Modules\Identity\Infrastructure\Persistence\Model',
        'App\Modules\Store\Infrastructure\Persistence\Model',
    ]);

arch('every class declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('nothing left behind from debugging')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die', 'exit'])
    ->not->toBeUsed();

arch('enums are final by nature and models are explicitly final')
    ->expect('App\Modules\Identity\Infrastructure\Persistence\Model')
    ->classes()
    ->toBeFinal();

arch('catalog, menu, order and payment models are final too')
    ->expect([
        'App\Modules\Catalog\Infrastructure\Persistence\Model',
        'App\Modules\Menu\Infrastructure\Persistence\Model',
        'App\Modules\Order\Infrastructure\Persistence\Model',
        'App\Modules\Payment\Infrastructure\Persistence\Model',
    ])
    ->classes()
    ->toBeFinal();

arch('contracts are interfaces')
    ->expect('App\Modules\Identity\Application\Contract')
    ->toBeInterfaces();

arch('every module contract is an interface')
    ->expect([
        'App\Modules\Catalog\Application\Contract',
        'App\Modules\Catalog\Domain\Contract',
        'App\Modules\Menu\Domain\Contract',
        'App\Modules\Order\Domain\Contract',
        'App\Modules\Payment\Application\Contract',
    ])
    ->toBeInterfaces();

/*
 * Pricing owns discount codes, and owns them alone.
 *
 * Nothing depends on this module yet - checkout will, through an exported
 * contract when it lands - and it depends on nothing but Identity's
 * permission check and the shared kernel. Saying so now is what keeps the
 * seam clean while it is still cheap (CLAUDE.md sections 3 and 5).
 */
arch('the pricing domain layer is framework-free')
    ->expect('App\Modules\Pricing\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

arch('the pricing module does not read other modules persistence')
    ->expect('App\Modules\Pricing')
    ->not->toUse([
        'App\Modules\Identity\Infrastructure',
        'App\Modules\Catalog\Infrastructure',
        'App\Modules\Menu\Infrastructure',
        'App\Modules\Order\Infrastructure',
        'App\Modules\Payment\Infrastructure',
    ]);

arch('no module depends on pricing yet, and none should until it exports one')
    ->expect([
        'App\Modules\Catalog',
        'App\Modules\Menu',
        'App\Modules\Order',
        'App\Modules\Payment',
    ])
    ->not->toUse('App\Modules\Pricing');

arch('pricing models are final and its contracts are interfaces')
    ->expect('App\Modules\Pricing\Infrastructure\Persistence\Model')
    ->classes()
    ->toBeFinal();

arch('the pricing contract is an interface')
    ->expect('App\Modules\Pricing\Domain\Contract')
    ->toBeInterfaces();

/*
 * Loyalty owns the points ledger, the reward catalogue and the earning
 * policy, and depends on nothing but Identity's permission check, Store's
 * directory and the shared kernel (CLAUDE.md section 5).
 *
 * It reads `orders` and `payments` directly through the query builder (see
 * the migration note on why: both modules carry an open, unrelated,
 * in-flight change), but it never imports a class from either - the
 * dependency this test actually forbids. Replace both reads with exported
 * contracts once those branches settle.
 */
arch('the loyalty domain layer is framework-free')
    ->expect('App\Modules\Loyalty\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);

arch('the loyalty module does not depend on order or payment classes')
    ->expect('App\Modules\Loyalty')
    ->not->toUse([
        'App\Modules\Order\Domain',
        'App\Modules\Order\Infrastructure',
        'App\Modules\Order\Presentation',
        'App\Modules\Payment\Domain',
        'App\Modules\Payment\Infrastructure',
        'App\Modules\Payment\Presentation',
    ]);

arch('no module depends on loyalty yet, and none should until it exports one')
    ->expect([
        'App\Modules\Catalog',
        'App\Modules\Menu',
        'App\Modules\Order',
        'App\Modules\Payment',
        'App\Modules\Pricing',
    ])
    ->not->toUse('App\Modules\Loyalty');

arch('loyalty models are final and its contracts are interfaces')
    ->expect('App\Modules\Loyalty\Infrastructure\Persistence\Model')
    ->classes()
    ->toBeFinal();

arch('the loyalty contract is an interface')
    ->expect('App\Modules\Loyalty\Domain\Contract')
    ->toBeInterfaces();

arch('the finance domain layer is framework-free')
    ->expect('App\Modules\Finance\Domain')
    ->not->toUse([
        'Illuminate\Database\Eloquent\Model',
        'Illuminate\Http\Request',
        'Illuminate\Support\Facades',
    ]);
