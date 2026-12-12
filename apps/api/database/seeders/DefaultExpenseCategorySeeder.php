<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Finance\Domain\Enum\ExpenseCategoryStatus;
use App\Modules\Finance\Infrastructure\Persistence\Model\ExpenseCategory;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use App\Shared\Domain\ValueObject\DisplayName;
use Illuminate\Database\Seeder;

/**
 * A starting set of spending headings for each store.
 *
 * A STARTING SET, not a policy. What a shop wants its costs grouped by is its
 * own decision (CLAUDE.md section 15), and every one of these can be renamed
 * or archived through the API. They exist so the first person to open the
 * expense form is not met with an empty picker and forced to invent a
 * taxonomy before they can record the electricity bill.
 *
 * Note what is absent: there is no "nguyên liệu" heading. Ingredient purchases
 * are recorded as goods receipts, become stock, and become an order line's
 * cost when a dish sells. A heading for them here would invite someone to
 * enter the same money twice and turn a profitable month into a loss.
 *
 * Reference data, safe in production, and idempotent: re-running reconciles
 * rather than duplicating, and it never resurrects a heading somebody
 * archived on purpose.
 */
final class DefaultExpenseCategorySeeder extends Seeder
{
    /** @var list<string> in the order a shop usually thinks about them */
    public const array DEFAULT_CATEGORIES = [
        'Thuê mặt bằng',
        'Lương nhân viên',
        'Điện nước',
        'Gas & chất đốt',
        'Bao bì & dụng cụ',
        'Vận chuyển & giao hàng',
        'Marketing',
        'Chi phí khác',
    ];

    public function run(): void
    {
        Store::query()->each(static function (Store $store): void {
            // Seeded once per store. A store that already has any heading at
            // all is one somebody has set up: leaving it alone is the only way
            // an archived default stays archived.
            if (ExpenseCategory::query()->where('store_id', $store->id)->exists()) {
                return;
            }

            foreach (self::DEFAULT_CATEGORIES as $sortOrder => $name) {
                ExpenseCategory::query()->create([
                    'store_id' => $store->id,
                    'name' => $name,
                    'name_key' => DisplayName::key($name),
                    'sort_order' => $sortOrder,
                    'status' => ExpenseCategoryStatus::Active->value,
                ]);
            }
        });
    }
}
