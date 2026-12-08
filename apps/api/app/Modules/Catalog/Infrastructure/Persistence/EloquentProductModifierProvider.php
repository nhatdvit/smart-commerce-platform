<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Persistence;

use App\Modules\Catalog\Application\Contract\ProvidesProductModifiers;
use App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot;
use App\Modules\Catalog\Application\DTO\ModifierOptionSnapshot;
use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierGroup as GroupModel;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ModifierOption as OptionModel;
use App\Modules\Catalog\Infrastructure\Persistence\Model\ProductModifierGroup as AttachmentModel;
use App\Shared\Domain\ValueObject\Money;

/**
 * Serves Catalog's exported modifier read model to other modules.
 *
 * Two queries for a whole menu rather than one per dish: the attachments for
 * every product at once, then the groups those attachments name. The Menu
 * module renders a storefront from one call and checkout prices a basket
 * from another, neither touching these tables itself.
 */
final class EloquentProductModifierProvider implements ProvidesProductModifiers
{
    public function forStore(string $storeId, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $attachments = AttachmentModel::query()
            ->where('store_id', $storeId)
            ->whereIn('product_id', array_values(array_unique($productIds)))
            ->orderBy('sort_order')
            ->get();

        if ($attachments->isEmpty()) {
            return [];
        }

        /** @var list<string> $groupIds */
        $groupIds = array_values(array_unique($attachments->pluck('modifier_group_id')->all()));

        $groups = GroupModel::query()
            ->where('store_id', $storeId)
            ->whereIn('id', $groupIds)
            // Only ACTIVE: a draft is never sellable, a retired group is
            // not offered. Attachments stay either way, so activating it
            // again restores the dishes that asked it.
            ->where('status', CatalogStatus::Active->value)
            ->with(['options' => static fn ($query) => $query
                // A draft or archived option is not offered; one that has
                // merely run out is kept, carrying isSelectable: false, so
                // a storefront can grey it.
                ->where('status', CatalogStatus::Active->value)
                ->orderBy('sort_order')
                ->orderBy('name')])
            ->get()
            ->keyBy('id');

        /** @var array<string, list<ModifierGroupSnapshot>> $byProduct */
        $byProduct = [];

        foreach ($attachments as $attachment) {
            $group = $groups->get($attachment->modifier_group_id);

            if (! $group instanceof GroupModel) {
                continue;
            }

            $byProduct[$attachment->product_id][] = $this->toSnapshot($group, $attachment->sort_order);
        }

        return $byProduct;
    }

    private function toSnapshot(GroupModel $group, int $sortOrder): ModifierGroupSnapshot
    {
        return new ModifierGroupSnapshot(
            groupId: $group->id,
            name: $group->name,
            helpText: $group->help_text,
            minSelect: $group->min_select,
            maxSelect: $group->max_select,
            options: array_values($group->options
                ->map(static fn (OptionModel $option): ModifierOptionSnapshot => new ModifierOptionSnapshot(
                    optionId: $option->id,
                    name: $option->name,
                    priceDelta: Money::vnd($option->price_delta_amount),
                    // Status is already filtered to ACTIVE above, so
                    // what is left to ask is whether the kitchen still has it.
                    isSelectable: $option->is_available,
                    sortOrder: $option->sort_order,
                ))
                ->all()),
            // The attachment's order, not the group's own: the same "Topping"
            // group may come second on a bánh mì and first on a bowl of phở.
            sortOrder: $sortOrder,
        );
    }
}
