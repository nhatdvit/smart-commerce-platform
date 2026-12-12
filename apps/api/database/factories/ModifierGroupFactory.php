<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierGroup;
use App\Shared\Domain\ValueObject\DisplayName;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModifierGroup>
 */
final class ModifierGroupFactory extends Factory
{
    protected $model = ModifierGroup::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            // store_id is set by the caller: every composite foreign key
            // below this row depends on it matching.
            'name' => 'Topping',
            'help_text' => null,
            // Optional and unlimited by default: the shape that constrains
            // nothing, so a test asking about a rule has to opt into it.
            'min_select' => 0,
            'max_select' => null,
            'status' => CatalogStatus::Active,
            'sort_order' => 0,
        ];
    }

    /** The comparison key is derived after overrides, never passed in. */
    public function configure(): static
    {
        return $this->afterMaking(static function (ModifierGroup $group): void {
            $group->name_key = DisplayName::key($group->name);
        });
    }

    public function inStore(string $storeId): static
    {
        return $this->state(fn (): array => ['store_id' => $storeId]);
    }

    /** Exactly one answer, which is what "Chọn 1 loại nhân" means. */
    public function requiredOne(): static
    {
        return $this->state(fn (): array => ['min_select' => 1, 'max_select' => 1]);
    }

    public function selecting(int $min, ?int $max): static
    {
        return $this->state(fn (): array => ['min_select' => $min, 'max_select' => $max]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['status' => CatalogStatus::Archived]);
    }
}
