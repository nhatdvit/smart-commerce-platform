<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Entity;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * A question a dish asks before it can be made: "Chọn nhân", "Thêm topping".
 *
 * Master data, store-scoped, attached to products through
 * `product_modifier_groups`. A group is configured once and reused: the same
 * "Topping" group can hang off every bánh mì on the menu.
 *
 * **How many may be chosen is one pair of numbers.** `minSelect` and
 * `maxSelect` describe every shape a shop needs - a required single
 * choice is (1, 1), an optional "up to three" is (0, 3), a required pair is
 * (2, 2) - and "bắt buộc" is simply `minSelect >= 1`. A separate
 * `isRequired` flag or a `selectionType` enum would be a second way to say
 * the same thing, and the two would eventually disagree.
 *
 * What this entity owns is whether the group describes a choice somebody can
 * actually make. Whether a particular BASKET satisfies it is a different
 * question, asked at checkout against the exported read model - see
 * {@see \App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot}.
 */
final readonly class ModifierGroup
{
    /** @param  list<ModifierOption>  $options */
    private function __construct(
        public ?string $id,
        public string $storeId,
        public string $name,
        public ?string $helpText,
        public int $minSelect,
        public ?int $maxSelect,
        public CatalogStatus $status,
        public int $sortOrder,
        public array $options,
    ) {}

    /**
     * @param  string|null  $id  null for a group that does not exist yet
     * @param  list<ModifierOption>  $options
     */
    public static function create(
        ?string $id,
        string $storeId,
        string $name,
        ?string $helpText,
        int $minSelect,
        ?int $maxSelect,
        CatalogStatus $status,
        int $sortOrder,
        array $options,
    ): self {
        $name = DisplayName::normalise($name);

        if ($name === '') {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier group needs a name',
                [['field' => 'name', 'message' => 'Nhóm tuỳ chọn cần có tên.']],
            );
        }

        // A group with nothing in it asks a question with no answers. If it
        // is also required, the dish it hangs off cannot be ordered at all.
        if ($options === []) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier group needs at least one option',
                [['field' => 'options', 'message' => 'Nhóm tuỳ chọn cần ít nhất một lựa chọn.']],
            );
        }

        self::assertOptionNamesAreDistinct($options);
        // Only options a customer could be offered count towards the range.
        $offered = array_filter($options, static fn (ModifierOption $option): bool => $option->status->isListable());

        self::assertSelectionRangeIsSatisfiable($minSelect, $maxSelect, count($offered));

        return new self(
            $id,
            $storeId,
            $name,
            $helpText === null || trim($helpText) === '' ? null : trim($helpText),
            $minSelect,
            $maxSelect,
            $status,
            $sortOrder,
            array_values($options),
        );
    }

    /** Whether a customer has to answer this before the dish can go in the cart. */
    public function isRequired(): bool
    {
        return $this->minSelect >= 1;
    }

    /** Radio buttons when only one may be picked, checkboxes otherwise. */
    public function allowsMultiple(): bool
    {
        return $this->maxSelect !== 1;
    }

    /** Whether a menu may offer this group at all. */
    public function isListable(): bool
    {
        return $this->status->isListable();
    }

    /** @param list<ModifierOption> $options */
    private static function assertOptionNamesAreDistinct(array $options): void
    {
        $seen = [];

        foreach ($options as $option) {
            // A retired option keeps its name without reserving it: the
            // unique index ignores it too.
            if ($option->status->isArchived()) {
                continue;
            }

            // Case-insensitive, like every other name comparison here: two
            // options called "Thêm trứng" and "thêm trứng" are one topping on
            // a receipt, and the database index uses this very key.
            $key = DisplayName::key($option->name);

            if (isset($seen[$key])) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    sprintf('Modifier option "%s" is listed twice', $option->name),
                    [['field' => 'options', 'message' => sprintf('Tuỳ chọn "%s" bị trùng.', $option->name)]],
                );
            }

            $seen[$key] = true;
        }
    }

    /**
     * The numbers have to describe a choice a customer can actually make.
     *
     * A maximum of zero is not an optional group, it is a group nobody can
     * pick from; a maximum below the minimum is unsatisfiable; and a minimum
     * above the number of options on offer means the dish can never be
     * ordered, which is the failure a shop would discover from a customer
     * rather than from this form. The first two are also CHECK constraints;
     * the third cannot be, because it spans two tables.
     */
    private static function assertSelectionRangeIsSatisfiable(
        int $minSelect,
        ?int $maxSelect,
        int $optionCount,
    ): void {
        if ($minSelect < 0) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier group cannot require a negative number of selections',
                [['field' => 'min_select', 'message' => 'Số lựa chọn tối thiểu không được âm.']],
            );
        }

        if ($maxSelect !== null && $maxSelect < 1) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier group allowing no selections offers nothing',
                [['field' => 'max_select', 'message' => 'Số lựa chọn tối đa phải từ 1 trở lên.']],
            );
        }

        if ($maxSelect !== null && $maxSelect < $minSelect) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier group cannot allow fewer selections than it requires',
                [[
                    'field' => 'max_select',
                    'message' => 'Số lựa chọn tối đa phải lớn hơn hoặc bằng số tối thiểu.',
                ]],
            );
        }

        if ($minSelect > $optionCount) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier group requires more selections than it offers options',
                [[
                    'field' => 'min_select',
                    'message' => sprintf(
                        'Nhóm chỉ có %d lựa chọn nên không thể bắt buộc chọn %d.',
                        $optionCount,
                        $minSelect,
                    ),
                ]],
            );
        }
    }
}
