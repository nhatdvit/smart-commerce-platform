<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\Action;

use App\Modules\Menu\Application\Contract\ManagesMenuPortions;
use App\Modules\Order\Infrastructure\Persistence\Model\OrderItem as OrderItemModel;

/**
 * Gives an order's portions back to today's menu count.
 *
 * Called when an order will never be served - cancelled by the customer or the
 * shop, or expired - next to the discount-code release it travels with. It
 * returns exactly what each line recorded taking at checkout, which is not
 * always the line's quantity: a bottled drink is not counted and took nothing.
 *
 * Idempotent by construction. Each line is zeroed as it is returned, so a
 * second call - a retry, or an order that somehow reaches a terminal status
 * twice - finds nothing owed and changes nothing. Runs inside the caller's
 * transaction, after the order row is locked, so the status move, the coupon
 * and the portions all land together or not at all.
 */
final readonly class ReleaseOrderPortions
{
    public function __construct(private ManagesMenuPortions $portions) {}

    public function handle(string $storeId, string $orderId): void
    {
        $lines = OrderItemModel::query()
            ->where('store_id', $storeId)
            ->where('order_id', $orderId)
            ->where('portions_taken', '>', 0)
            ->whereNotNull('menu_item_id')
            ->lockForUpdate()
            ->get();

        if ($lines->isEmpty()) {
            return;
        }

        /** @var array<string, int> $owed */
        $owed = [];

        foreach ($lines as $line) {
            $owed[(string) $line->menu_item_id] = ($owed[(string) $line->menu_item_id] ?? 0) + $line->portions_taken;
        }

        $this->portions->giveBack($storeId, $owed);

        OrderItemModel::query()
            ->whereKey($lines->modelKeys())
            ->update(['portions_taken' => 0]);
    }
}
