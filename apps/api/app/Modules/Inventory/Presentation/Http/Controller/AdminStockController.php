<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Controller;

use App\Modules\Inventory\Domain\Entity\Ingredient;
use App\Modules\Inventory\Presentation\Http\Resource\StockBalanceResource;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Presentation\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * What is on the shelf, and how it got there.
 *
 * Read-only by design: there is no endpoint here that changes a balance,
 * because the ledger has no way to set one. Stock moves by receiving goods,
 * by selling, or by a recorded adjustment - never by writing a number.
 *
 * These two reads join across ingredients and units, so they use the query
 * builder rather than a repository returning entities: the answer is a
 * report row, not a domain object, and building ingredients just to flatten
 * them again would be a query per row (CLAUDE.md section 10).
 */
final class AdminStockController extends Controller
{
    /** Every ingredient's current level, lowest relative to its floor first. */
    public function balances(Request $request, StoreContext $storeContext): JsonResponse
    {
        Gate::authorize('viewAny', Ingredient::class);

        $storeId = $storeContext->require()->id;
        $canSeeCost = Gate::allows('viewCost', Ingredient::class);

        $rows = DB::table('ingredients as i')
            ->leftJoin('inventory_balances as b', 'b.ingredient_id', '=', 'i.id')
            ->join('units as u', 'u.id', '=', 'i.base_unit_id')
            ->where('i.store_id', $storeId)
            ->where('i.status', 'ACTIVE')
            ->orderBy('i.name')
            ->get([
                'i.id as ingredient_id',
                'i.name as ingredient_name',
                'i.code as ingredient_code',
                'i.min_stock',
                'u.code as base_unit_code',
                DB::raw('COALESCE(b.quantity, 0) as quantity'),
                DB::raw('COALESCE(b.value_amount, 0) as value_amount'),
                DB::raw('COALESCE(b.average_unit_cost, 0) as average_unit_cost'),
            ]);

        $items = $rows->map(static function (object $row) use ($canSeeCost): array {
            /** @var numeric-string|null $minStock a NUMERIC column, or absent */
            $minStock = $row->min_stock === null ? null : (string) $row->min_stock;
            /** @var numeric-string $quantity COALESCEd from a NUMERIC column */
            $quantity = (string) $row->quantity;

            return (new StockBalanceResource([
                'ingredient_id' => (string) $row->ingredient_id,
                'ingredient_name' => (string) $row->ingredient_name,
                'ingredient_code' => (string) $row->ingredient_code,
                'base_unit_code' => (string) $row->base_unit_code,
                'quantity' => $quantity,
                'value_amount' => (int) $row->value_amount,
                'average_unit_cost' => (string) $row->average_unit_cost,
                'min_stock' => $minStock,
                // An ingredient with no floor never warns: silence is the
                // honest answer when nobody has said what "low" means here.
                'is_low' => $minStock !== null && bccomp($quantity, $minStock, 4) <= 0,
            ], $canSeeCost))->resolve();
        })->values()->all();

        return new JsonResponse(['items' => $items]);
    }

    /** The ledger for one ingredient, or the whole store, newest first. */
    public function movements(Request $request, StoreContext $storeContext): JsonResponse
    {
        Gate::authorize('viewAny', Ingredient::class);

        $storeId = $storeContext->require()->id;
        $canSeeCost = Gate::allows('viewCost', Ingredient::class);
        $ingredientId = $request->query('ingredient_id');
        $limit = min(max((int) $request->query('limit', '50'), 1), 100);

        $query = DB::table('inventory_movements as m')
            ->join('ingredients as i', 'i.id', '=', 'm.ingredient_id')
            // The unit the quantities are in. Without it a client has to
            // invent a label, and an invented unit on a cost figure is worse
            // than no unit at all.
            ->join('units as u', 'u.id', '=', 'i.base_unit_id')
            // Who did it. The column has always been written; it simply was
            // not read back, so the ledger could not answer "who" - the one
            // question an unexplained movement actually raises.
            ->leftJoin('users as a', 'a.id', '=', 'm.actor_id')
            ->where('m.store_id', $storeId)
            ->orderByDesc('m.occurred_at')
            ->orderByDesc('m.id')
            ->limit($limit);

        if (is_string($ingredientId) && $ingredientId !== '') {
            $query->where('m.ingredient_id', $ingredientId);
        }

        $items = $query->get([
            'm.id', 'm.ingredient_id', 'i.name as ingredient_name', 'u.code as base_unit_code', 'm.type',
            'm.quantity', 'm.unit_cost', 'm.total_cost_amount', 'm.balance_after',
            'm.reference_type', 'm.reference_id', 'm.note', 'm.occurred_at', 'a.full_name as actor_name',
        ])->map(static function (object $row) use ($canSeeCost): array {
            $shape = [
                'id' => (string) $row->id,
                'ingredient_id' => (string) $row->ingredient_id,
                'ingredient_name' => (string) $row->ingredient_name,
                'base_unit_code' => (string) $row->base_unit_code,
                'type' => (string) $row->type,
                'quantity' => (string) $row->quantity,
                'balance_after' => (string) $row->balance_after,
                'reference_type' => $row->reference_type === null ? null : (string) $row->reference_type,
                'reference_id' => $row->reference_id === null ? null : (string) $row->reference_id,
                'actor_name' => $row->actor_name === null ? null : (string) $row->actor_name,
                'note' => $row->note === null ? null : (string) $row->note,
                'occurred_at' => (string) $row->occurred_at,
            ];

            // Omitted rather than nulled for a viewer without cost access -
            // see StockBalanceResource for why.
            if ($canSeeCost) {
                $shape['unit_cost'] = (string) $row->unit_cost;
                $shape['total_cost_amount'] = (string) $row->total_cost_amount;
            }

            return $shape;
        })->values()->all();

        return new JsonResponse(['items' => $items]);
    }
}
