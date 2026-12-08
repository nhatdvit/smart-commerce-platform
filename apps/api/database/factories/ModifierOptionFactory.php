<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierOption;
use App\Shared\Domain\ValueObject\DisplayName;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModifierOption>
 */
final class ModifierOptionFactory extends Factory
{
    protected $model = ModifierOption::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            // store_id and modifier_group_id are set together by the caller:
            // the composite foreign key refuses an option whose store does
            // not match its group, which is the point of that key.
            'name' => 'Thêm trứng',
            'price_delta_amount' => 5_000,
            // Null, not zero: "nobody has said what this costs" is the
            // default state, and a test that cares sets it.
            'cost_price_amount' => null,
            'currency' => 'VND',
            'is_available' => true,
            'status' => CatalogStatus::Active,
            'sort_order' => 0,
        ];
    }

    /** The comparison key is derived after overrides, never passed in. */
    public function configure(): static
    {
        return $this->afterMaking(static function (ModifierOption $option): void {
            $option->name_key = DisplayName::key($option->name);
        });
    }

    public function forGroup(string $groupId, string $storeId): static
    {
        return $this->state(fn (): array => [
            'modifier_group_id' => $groupId,
            'store_id' => $storeId,
        ]);
    }

    public function priced(int $amount): static
    {
        return $this->state(fn (): array => ['price_delta_amount' => $amount]);
    }

    public function costing(?int $amount): static
    {
        return $this->state(fn (): array => ['cost_price_amount' => $amount]);
    }

    /** Run out this morning, but not retired - the storefront greys it. */
    public function soldOut(): static
    {
        return $this->state(fn (): array => ['is_available' => false]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['status' => CatalogStatus::Archived]);
    }
}
