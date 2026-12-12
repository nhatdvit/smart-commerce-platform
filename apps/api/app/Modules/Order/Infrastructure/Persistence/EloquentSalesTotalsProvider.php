<?php

declare(strict_types=1);

namespace App\Modules\Order\Infrastructure\Persistence;

use App\Modules\Order\Application\Contract\ProvidesSalesTotals;
use App\Modules\Order\Application\DTO\SalesTotals;
use App\Modules\Order\Application\DTO\SoldProductTotals;
use App\Modules\Order\Domain\Enum\OrderStatus;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Serves Order's reporting read model: two aggregate queries, no rows loaded.
 *
 * The query builder rather than entities, deliberately. The answer here is a
 * set of report figures, not a set of orders, and hydrating a thousand orders
 * and their lines to add up two columns would be the slowest possible way to
 * do it (CLAUDE.md section 10). It is also why the profit figures do not
 * inherit the admin dashboard's thousand-order page cap: the database adds
 * these up, so a busy month is one query either way.
 *
 * Which orders count as sales is `OrderStatus::isInService()`, the enum's own
 * answer, so this file cannot drift from the state machine.
 */
final class EloquentSalesTotalsProvider implements ProvidesSalesTotals
{
    public function forRange(string $storeId, CarbonImmutable $from, CarbonImmutable $to): SalesTotals
    {
        $statuses = array_values(array_map(
            static fn (OrderStatus $status): string => $status->value,
            array_filter(OrderStatus::cases(), static fn (OrderStatus $status): bool => $status->isInService()),
        ));

        $orders = DB::table('orders')
            ->where('store_id', $storeId)
            ->whereIn('status', $statuses)
            // Half-open, matching EloquentOrderRepository's placed-at filter,
            // so an order placed exactly on a boundary lands in one window and
            // not in both.
            ->where('placed_at', '>=', $from)
            ->where('placed_at', '<', $to)
            ->selectRaw('COUNT(*) AS order_count, COALESCE(SUM(total_amount), 0) AS revenue')
            ->first();

        // The toppings' cost, rolled up to one row per line before the join
        // so a line with three toppings is not counted three times.
        $toppings = DB::table('order_item_modifiers')
            ->where('store_id', $storeId)
            ->groupBy('order_item_id')
            ->selectRaw('
                order_item_id,
                COALESCE(SUM(unit_cost_amount), 0) AS topping_cost,
                SUM(CASE WHEN unit_cost_amount IS NULL THEN 1 ELSE 0 END) AS unknown_toppings
            ');

        // A line is costed only when the dish AND every topping on it are,
        // matching OrderItem::lineCost().
        $costed = '(oi.unit_cost_amount IS NOT NULL AND COALESCE(m.unknown_toppings, 0) = 0)';

        $rows = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->leftJoinSub($toppings, 'm', 'm.order_item_id', '=', 'oi.id')
            ->where('o.store_id', $storeId)
            ->whereIn('o.status', $statuses)
            ->where('o.placed_at', '>=', $from)
            ->where('o.placed_at', '<', $to)
            /*
             * Grouped by the variant AND by the snapshotted names. A dish
             * renamed mid-window shows up as two rows, which is what the
             * receipts actually say; grouping by id alone would relabel the
             * older sales with today's name, and grouping by name alone would
             * merge two different dishes that happen to share one.
             */
            ->groupBy('oi.product_variant_id', 'oi.product_name', 'oi.variant_name')
            ->selectRaw("
                oi.product_variant_id,
                oi.product_name,
                oi.variant_name,
                COALESCE(SUM(oi.quantity), 0) AS quantity,
                COALESCE(SUM(oi.line_total_amount), 0) AS revenue,
                COALESCE(SUM(CASE WHEN {$costed} THEN (oi.unit_cost_amount + COALESCE(m.topping_cost, 0)) * oi.quantity END), 0) AS costed_cogs,
                COALESCE(SUM(CASE WHEN {$costed} THEN 0 ELSE oi.quantity END), 0) AS uncosted_quantity,
                SUM(CASE WHEN {$costed} THEN 1 ELSE 0 END) AS costed_lines,
                SUM(CASE WHEN {$costed} THEN 0 ELSE 1 END) AS uncosted_lines
            ")
            ->orderByDesc('revenue')
            ->get();

        $costedCogs = 0;
        $costedLines = 0;
        $uncostedLines = 0;
        $products = [];

        foreach ($rows as $row) {
            $costedCogs += (int) $row->costed_cogs;
            $costedLines += (int) $row->costed_lines;
            $uncostedLines += (int) $row->uncosted_lines;

            $products[] = new SoldProductTotals(
                variantId: $row->product_variant_id === null ? null : (string) $row->product_variant_id,
                productName: (string) $row->product_name,
                variantName: (string) $row->variant_name,
                quantity: (int) $row->quantity,
                revenue: Money::vnd((int) $row->revenue),
                costedCogs: Money::vnd((int) $row->costed_cogs),
                uncostedQuantity: (int) $row->uncosted_quantity,
            );
        }

        return new SalesTotals(
            revenue: Money::vnd($orders === null ? 0 : (int) $orders->revenue),
            orderCount: $orders === null ? 0 : (int) $orders->order_count,
            costedCogs: Money::vnd($costedCogs),
            costedLineCount: $costedLines,
            uncostedLineCount: $uncostedLines,
            products: $products,
        );
    }
}
