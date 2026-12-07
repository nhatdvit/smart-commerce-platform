<?php

declare(strict_types=1);

namespace App\Modules\Order\Application;

use App\Modules\Catalog\Application\Contract\ProvidesVariantCosts;
use App\Modules\Menu\Application\ComposeTodayMenu;
use App\Modules\Menu\Application\DTO\MenuItemView;
use App\Modules\Order\Application\DTO\CreateOrderLineInput;
use App\Modules\Order\Domain\Entity\OrderItem as OrderItemEntity;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * Requested lines, repriced against the live menu and never trusted from the
 * client (CLAUDE.md section 6). Checkout and the coupon quote share it, so the
 * discount a customer is shown is worked out on the price they will pay.
 */
final readonly class PriceOrderLines
{
    public function __construct(
        private ComposeTodayMenu $todayMenu,
        private ProvidesVariantCosts $variantCosts,
    ) {}

    /**
     * @param  list<CreateOrderLineInput>  $requested
     * @return list<OrderItemEntity>
     */
    public function handle(string $storeId, array $requested): array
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

        return $lines;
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
