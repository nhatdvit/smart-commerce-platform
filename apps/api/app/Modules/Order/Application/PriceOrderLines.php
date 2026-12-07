<?php

declare(strict_types=1);

namespace App\Modules\Order\Application;

use App\Modules\Catalog\Application\Contract\ProvidesVariantCosts;
use App\Modules\Menu\Application\ComposeTodayMenu;
use App\Modules\Menu\Application\DTO\MenuItemView;
use App\Modules\Order\Application\DTO\CreateOrderLineInput;
use App\Modules\Order\Application\DTO\PricedCart;
use App\Modules\Order\Domain\Entity\OrderItem as OrderItemEntity;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * Requested lines, repriced against the live menu and never trusted from the
 * client (CLAUDE.md section 6). Checkout and the coupon quote share it, so the
 * discount a customer is shown is worked out on the price they will pay.
 *
 * It also decides whether the basket can be collected today at all: a dish
 * sold to order carries a notice in days, and the two kinds of dish cannot
 * travel in one order (see {@see self::assertOneKindOfSale()}).
 */
final readonly class PriceOrderLines
{
    public function __construct(
        private ComposeTodayMenu $todayMenu,
        private ProvidesVariantCosts $variantCosts,
    ) {}

    /**
     * @param  list<CreateOrderLineInput>  $requested
     */
    public function handle(string $storeId, array $requested): PricedCart
    {
        $menu = $this->todayMenu->forStore($storeId);

        if ($menu === null) {
            throw new BusinessRuleViolation(ErrorCode::ResourceNotFound, 'No menu is currently available');
        }

        $byMenuItemId = [];
        foreach ($menu->items as $view) {
            if ($view->item->id !== null) {
                $byMenuItemId[$view->item->id] = $view;
            }
        }

        /** @var array<int, MenuItemView> $views */
        $views = [];

        foreach ($requested as $sortOrder => $line) {
            $view = $byMenuItemId[$line->menuItemId] ?? null;

            if ($view === null) {
                throw new BusinessRuleViolation(
                    ErrorCode::MenuUnavailable,
                    'An item in the cart is no longer on the menu',
                    [['field' => sprintf('items.%d.menu_item_id', $sortOrder), 'message' => 'Món này không còn trong thực đơn.']],
                );
            }

            if (! $view->item->isAvailable) {
                throw new BusinessRuleViolation(
                    ErrorCode::OutOfStock,
                    'An item in the cart is sold out',
                    [[
                        'field' => sprintf('items.%d.menu_item_id', $sortOrder),
                        'message' => sprintf('"%s" hiện đã hết.', $view->variant->productName),
                    ]],
                );
            }

            $views[$sortOrder] = $view;
        }

        $this->assertOneKindOfSale($views);
        $this->assertPortionsCoverTheCart($requested, $views);

        /*
         * What each dish costs the shop, read once for the whole cart and
         * snapshotted onto the line for the same reason the price is. A variant
         * with no recorded cost is absent from this map and the line stores
         * null: an unknown, never a zero (CLAUDE.md section 6).
         */
        $costs = $this->variantCosts->forStore($storeId, array_values(array_map(
            static fn (MenuItemView $view): string => $view->variant->variantId,
            $views,
        )));

        $lines = [];

        foreach ($requested as $sortOrder => $line) {
            $view = $views[$sortOrder];

            $lines[] = OrderItemEntity::create(
                id: null,
                productId: $view->variant->productId,
                variantId: $view->variant->variantId,
                productName: $view->variant->productName,
                variantName: $view->variant->variantName,
                quantity: $line->quantity,
                unitPrice: $view->item->price,
                sortOrder: $sortOrder,
                note: $line->note,
                unitCost: $costs[$view->variant->variantId] ?? null,
            );
        }

        $noticeDays = 0;

        foreach ($views as $view) {
            $noticeDays = max($noticeDays, $view->item->noticeDays());
        }

        return new PricedCart($lines, $noticeDays);
    }

    /**
     * Refuses a basket that mixes today's tray with a dish made to order.
     *
     * One order has one collection date, and the two kinds cannot share it: a
     * bánh mì wanted in two days is not this morning's bánh mì, and taking a
     * portion off today's count for it would sell the same portion twice. Until
     * portions are counted per day - a decision this project has not made
     * (CLAUDE.md section 15) - the honest answer is two orders, and saying so
     * plainly beats quietly promising the wrong day.
     *
     * @param  array<int, MenuItemView>  $views
     */
    private function assertOneKindOfSale(array $views): void
    {
        $preorder = [];
        $today = [];

        foreach ($views as $view) {
            if ($view->item->saleMode->needsNotice()) {
                $preorder[] = $view->variant->productName;
            } else {
                $today[] = $view->variant->productName;
            }
        }

        if ($preorder === [] || $today === []) {
            return;
        }

        throw new BusinessRuleViolation(
            ErrorCode::ValidationFailed,
            'A cart cannot mix preordered dishes with dishes sold today',
            [[
                'field' => 'items',
                'message' => sprintf(
                    'Món đặt trước ("%s") cần đặt thành đơn riêng, không gộp với món bán trong ngày ("%s").',
                    $preorder[0],
                    $today[0],
                ),
            ]],
        );
    }

    /**
     * Refuses a cart asking for more portions than are left, naming the dish.
     *
     * This is the friendly answer, read from the menu composed a moment ago, so
     * a customer is told "only 3 left" at the quote rather than at the very
     * end. It is not the guard against overselling: that is the row-locked
     * count in `ManagesMenuPortions::take()`, inside the checkout transaction,
     * which sees what other customers have just taken. The same dish can sit on
     * more than one line, so lines are summed per menu item first.
     *
     * @param  list<CreateOrderLineInput>  $requested
     * @param  array<int, MenuItemView>  $views
     */
    private function assertPortionsCoverTheCart(array $requested, array $views): void
    {
        /** @var array<string, int> $wanted */
        $wanted = [];
        /** @var array<string, int> $firstLine */
        $firstLine = [];

        foreach ($requested as $sortOrder => $line) {
            $wanted[$line->menuItemId] = ($wanted[$line->menuItemId] ?? 0) + $line->quantity;
            $firstLine[$line->menuItemId] ??= $sortOrder;
        }

        foreach ($wanted as $menuItemId => $quantity) {
            $sortOrder = $firstLine[$menuItemId];
            $view = $views[$sortOrder];
            $left = $view->item->availableQuantity;

            if ($left === null || $left >= $quantity) {
                continue;
            }

            throw new BusinessRuleViolation(
                ErrorCode::OutOfStock,
                'An item in the cart has fewer portions left than were asked for',
                [[
                    'field' => sprintf('items.%d.quantity', $sortOrder),
                    'message' => $left > 0
                        ? sprintf('"%s" chỉ còn %d suất.', $view->variant->productName, $left)
                        : sprintf('"%s" hiện đã hết.', $view->variant->productName),
                ]],
            );
        }
    }
}
