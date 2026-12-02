<?php

declare(strict_types=1);

namespace App\Modules\Order\Application;

use App\Modules\Menu\Application\ComposeTodayMenu;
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
    public function __construct(private ComposeTodayMenu $todayMenu) {}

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

        $lines = [];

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
            );
        }

        return $lines;
    }
}
