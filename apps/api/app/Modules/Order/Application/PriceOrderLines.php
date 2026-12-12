<?php

declare(strict_types=1);

namespace App\Modules\Order\Application;

use App\Modules\Catalog\Application\Contract\ProvidesModifierOptionCosts;
use App\Modules\Catalog\Application\Contract\ProvidesVariantCosts;
use App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot;
use App\Modules\Menu\Application\ComposeTodayMenu;
use App\Modules\Menu\Application\DTO\MenuItemView;
use App\Modules\Order\Application\DTO\CreateOrderLineInput;
use App\Modules\Order\Application\DTO\PricedCart;
use App\Modules\Order\Domain\Entity\OrderItem as OrderItemEntity;
use App\Modules\Order\Domain\ValueObject\OrderItemModifier;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * Requested lines, repriced against the live menu and never trusted from the
 * client (CLAUDE.md section 6). Checkout and the coupon quote share it, so the
 * discount a customer is shown is worked out on the price they will pay.
 *
 * Toppings go through the same mill. The client sends option IDS and nothing
 * else: what each is called, what it adds and whether it may be chosen at all
 * are read from Catalog's exported read model, through the very menu view the
 * storefront rendered from. A selection that breaks the group's rule - a
 * required question left unanswered, more picks than it allows, an option
 * belonging to another dish or one the kitchen has run out of - fails the
 * whole line rather than being quietly trimmed.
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
        private ProvidesModifierOptionCosts $modifierCosts,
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

        // The same for the toppings, in one call for the whole cart. Without
        // these a line holding an extra egg would report the egg's revenue
        // as pure profit.
        $optionCosts = $this->modifierCosts->forStore($storeId, $this->chosenOptionIds($requested));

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
                modifiers: $this->priceModifiers($line, $view, $sortOrder, $optionCosts),
                note: $line->note,
                sortOrder: $sortOrder,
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
     * Every option id the cart names, deduplicated, for one cost lookup.
     *
     * @param  list<CreateOrderLineInput>  $requested
     * @return list<string>
     */
    private function chosenOptionIds(array $requested): array
    {
        $ids = [];

        foreach ($requested as $line) {
            foreach ($line->modifierOptionIds as $optionId) {
                $ids[] = $optionId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The line's chosen toppings, checked against the dish and priced.
     *
     * Four rules, in the order a customer would hit them:
     *
     *  1. An option the dish does not offer is refused. That is what stops a
     *     basket naming a cheap topping from another dish, or from another
     *     store - the menu view only ever carries this store's groups.
     *  2. Every group the dish asks is then checked, including the ones the
     *     basket said nothing about: that is how a required question left
     *     unanswered is caught rather than silently skipped.
     *  3. An option that has run out is refused, not dropped - a customer
     *     who asked for an extra egg and is quietly given none finds out at
     *     the counter.
     *  4. What is left is priced from the server's own figures.
     *
     * Duplicates are collapsed first. There is no quantity on a modifier, so
     * the same topping twice can only be a client sending its checkbox state
     * carelessly; charging for it twice would be the worse reading.
     *
     * @param  array<string, Money>  $optionCosts
     * @return list<OrderItemModifier>
     */
    private function priceModifiers(
        CreateOrderLineInput $line,
        MenuItemView $view,
        int $sortOrder,
        array $optionCosts,
    ): array {
        $field = sprintf('items.%d.modifier_option_ids', $sortOrder);
        $chosen = array_values(array_unique($line->modifierOptionIds));

        /** @var array<string, list<string>> $byGroup */
        $byGroup = [];

        foreach ($chosen as $optionId) {
            $group = $this->groupOffering($view, $optionId);

            if ($group === null) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'A chosen modifier option is not offered by this dish',
                    [[
                        'field' => $field,
                        'message' => sprintf('"%s" không có tuỳ chọn này.', $view->variant->productName),
                    ]],
                );
            }

            $byGroup[$group->groupId][] = $optionId;
        }

        $modifiers = [];
        $position = 0;

        // Every group the dish asks, in its own order - not only the ones the
        // basket answered, or a required group nobody answered would pass.
        foreach ($view->modifierGroups as $group) {
            $picked = $byGroup[$group->groupId] ?? [];

            $group->assertSelection($picked, $field);

            foreach ($group->options as $option) {
                if (! in_array($option->optionId, $picked, true)) {
                    continue;
                }

                $modifiers[] = OrderItemModifier::create(
                    id: null,
                    groupId: $group->groupId,
                    optionId: $option->optionId,
                    groupName: $group->name,
                    optionName: $option->name,
                    unitPrice: $option->priceDelta,
                    unitCost: $optionCosts[$option->optionId] ?? null,
                    sortOrder: $position++,
                );
            }
        }

        return $modifiers;
    }

    /** Which of the dish's groups offers this option, or null if none does. */
    private function groupOffering(MenuItemView $view, string $optionId): ?ModifierGroupSnapshot
    {
        foreach ($view->modifierGroups as $group) {
            if ($group->option($optionId) !== null) {
                return $group;
            }
        }

        return null;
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
