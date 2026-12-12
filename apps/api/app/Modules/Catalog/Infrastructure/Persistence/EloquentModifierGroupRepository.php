<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Persistence;

use App\Modules\Catalog\Domain\Contract\ModifierGroupRepository;
use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Modules\Catalog\Domain\Entity\ModifierOption;
use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierGroup as GroupModel;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierOption as OptionModel;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Domain\ValueObject\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Eloquent implementation of the modifier seam.
 *
 * The only class in the module that knows `modifier_groups` and
 * `modifier_options` exist, and where rows become domain objects (CLAUDE.md
 * section 16). Everything it returns is store-scoped by construction.
 */
final class EloquentModifierGroupRepository implements ModifierGroupRepository
{
    public function findInStore(string $storeId, string $groupId): ?ModifierGroup
    {
        $row = $this->baseQuery($storeId)->whereKey($groupId)->first();

        return $row === null ? null : $this->toEntity($row);
    }

    public function allInStore(string $storeId, array $statuses = []): array
    {
        $query = $this->baseQuery($storeId);

        if ($statuses !== []) {
            $query->whereIn('status', array_map(
                static fn (CatalogStatus $status): string => $status->value,
                $statuses,
            ));
        }

        return array_values($query
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (GroupModel $row): ModifierGroup => $this->toEntity($row))
            ->all());
    }

    public function listableIdsInStore(string $storeId, array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        /** @var list<string> $ids */
        $ids = GroupModel::query()
            ->where('store_id', $storeId)
            ->whereIn('id', array_values(array_unique($groupIds)))
            ->where('status', '<>', CatalogStatus::Archived->value)
            ->pluck('id')
            ->all();

        return $ids;
    }

    public function liveNameExists(string $storeId, string $name, ?string $exceptGroupId = null): bool
    {
        // Compared on the stored key, which is the same key the unique index
        // uses, so this check and the constraint can never disagree.
        $query = GroupModel::query()
            ->where('store_id', $storeId)
            ->where('status', '<>', CatalogStatus::Archived->value)
            ->where('name_key', DisplayName::key($name));

        if ($exceptGroupId !== null) {
            $query->whereKeyNot($exceptGroupId);
        }

        return $query->exists();
    }

    public function create(ModifierGroup $group): ModifierGroup
    {
        $row = GroupModel::query()->create($this->columns($group));

        foreach ($group->options as $index => $option) {
            OptionModel::query()->create($this->optionColumns($row, $option, $index));
        }

        return $this->toEntity($this->baseQuery($group->storeId)->whereKey($row->id)->sole());
    }

    public function update(string $groupId, ModifierGroup $group): ModifierGroup
    {
        $row = $this->baseQuery($group->storeId)->whereKey($groupId)->sole();
        $row->fill($this->columns($group))->save();

        /** @var array<string, OptionModel> $existing */
        $existing = $row->options->keyBy('id')->all();
        $kept = [];

        foreach ($group->options as $option) {
            if ($option->id !== null && isset($existing[$option->id])) {
                $kept[$option->id] = true;
            }
        }

        // Retired before anything is written, so removing "Pate" and adding a
        // new "Pate" in one save does not trip the live-name index.
        foreach ($existing as $id => $optionRow) {
            if (isset($kept[$id]) || $optionRow->status === CatalogStatus::Archived) {
                continue;
            }

            // Archived, never deleted: `order_item_modifiers` points at this
            // row with a restricting foreign key, and a receipt that lost
            // what it sold is worse than a retired row nobody offers.
            $optionRow->status = CatalogStatus::Archived;
            $optionRow->save();
        }

        foreach ($group->options as $index => $option) {
            $current = $option->id !== null ? ($existing[$option->id] ?? null) : null;

            if ($current === null) {
                OptionModel::query()->create($this->optionColumns($row, $option, $index));

                continue;
            }

            $current->fill($this->optionColumns($row, $option, $index))->save();
        }

        return $this->toEntity($this->baseQuery($group->storeId)->whereKey($groupId)->sole());
    }

    /**
     * Groups with their options, store-scoped.
     *
     * Options are eager-loaded because strict mode turns a lazy load into an
     * exception - which is the point: an N+1 on a list endpoint should fail
     * in development, not in production traffic.
     *
     * @return Builder<GroupModel>
     */
    private function baseQuery(string $storeId): Builder
    {
        return GroupModel::query()
            ->where('store_id', $storeId)
            ->with(['options' => static fn ($query) => $query->orderBy('sort_order')->orderBy('name')]);
    }

    /** @return array<string, mixed> */
    private function columns(ModifierGroup $group): array
    {
        return [
            'store_id' => $group->storeId,
            'name' => $group->name,
            'name_key' => DisplayName::key($group->name),
            'help_text' => $group->helpText,
            'min_select' => $group->minSelect,
            'max_select' => $group->maxSelect,
            'status' => $group->status->value,
            'sort_order' => $group->sortOrder,
        ];
    }

    /** @return array<string, mixed> */
    private function optionColumns(GroupModel $group, ModifierOption $option, int $index): array
    {
        return [
            'store_id' => $group->store_id,
            'modifier_group_id' => $group->id,
            'name' => $option->name,
            'name_key' => DisplayName::key($option->name),
            'price_delta_amount' => $option->priceDelta->amount,
            // Null stays null: an unknown cost must never be written as zero,
            // which would read as a hundred per cent margin downstream.
            'cost_price_amount' => $option->costPrice?->amount,
            'currency' => $option->priceDelta->currency,
            'is_available' => $option->isAvailable,
            'status' => $option->status->value,
            'sort_order' => $option->sortOrder !== 0 ? $option->sortOrder : $index,
        ];
    }

    private function toEntity(GroupModel $row): ModifierGroup
    {
        return ModifierGroup::create(
            $row->id,
            $row->store_id,
            $row->name,
            $row->help_text,
            $row->min_select,
            $row->max_select,
            $row->status,
            $row->sort_order,
            array_values($row->options
                ->map(static fn (OptionModel $option): ModifierOption => ModifierOption::create(
                    $option->id,
                    $option->name,
                    Money::vnd($option->price_delta_amount),
                    $option->is_available,
                    $option->status,
                    $option->sort_order,
                    $option->cost_price_amount === null ? null : Money::vnd($option->cost_price_amount),
                ))
                ->all()),
        );
    }
}
