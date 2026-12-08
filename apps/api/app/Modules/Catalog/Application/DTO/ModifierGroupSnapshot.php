<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\DTO;

use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * One modifier group as another module sees it, with the rule for answering it.
 *
 * The rule lives here, on the exported read model, rather than on
 * {@see \App\Modules\Catalog\Domain\Entity\ModifierGroup}, and that is not an
 * accident: the two answer different questions. The entity owns whether a
 * group is CONFIGURED sanely - a shop cannot require three choices from a
 * group of two - and that is checked when an admin saves it. This owns
 * whether a BASKET answers it, which is checked at checkout, in another
 * module, against data that module is not allowed to read the tables for
 * (CLAUDE.md section 3). Neither rule is the other one restated.
 *
 * Both `POST /orders/quote` and `POST /orders` call {@see self::assertSelection()},
 * so what a customer is quoted and what they are charged cannot disagree.
 */
final readonly class ModifierGroupSnapshot
{
    /** @param  list<ModifierOptionSnapshot>  $options */
    public function __construct(
        public string $groupId,
        public string $name,
        public ?string $helpText,
        public int $minSelect,
        public ?int $maxSelect,
        public array $options,
        public int $sortOrder,
    ) {}

    /** Whether the customer has to answer this before the dish can be ordered. */
    public function isRequired(): bool
    {
        return $this->minSelect >= 1;
    }

    /** One option by id, or null when it does not belong to this group. */
    public function option(string $optionId): ?ModifierOptionSnapshot
    {
        foreach ($this->options as $option) {
            if ($option->optionId === $optionId) {
                return $option;
            }
        }

        return null;
    }

    /**
     * What picking every one of `$optionIds` from this group adds, per unit.
     *
     * @param  list<string>  $optionIds
     */
    public function priceOf(array $optionIds): Money
    {
        $total = Money::zero();

        foreach ($this->options as $option) {
            if (in_array($option->optionId, $optionIds, true)) {
                $total = $total->plus($option->priceDelta);
            }
        }

        return $total;
    }

    /**
     * Refuses a selection this group does not allow, naming what is wrong.
     *
     * `$optionIds` is only the ids belonging to THIS group; the caller splits
     * a line's whole selection by group first. `$field` is the request path
     * the message hangs off, so a basket of five lines says which one.
     *
     * An option that has run out is refused rather than silently dropped: a
     * customer who asked for an extra egg and is quietly given none would
     * discover it at the counter.
     *
     * @param  list<string>  $optionIds
     */
    public function assertSelection(array $optionIds, string $field): void
    {
        $chosen = count($optionIds);

        if ($chosen < $this->minSelect) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                sprintf('Modifier group "%s" needs at least %d selections', $this->name, $this->minSelect),
                [[
                    'field' => $field,
                    'message' => $this->minSelect === 1
                        ? sprintf('Vui lòng chọn "%s".', $this->name)
                        : sprintf('"%s" cần chọn ít nhất %d mục.', $this->name, $this->minSelect),
                ]],
            );
        }

        if ($this->maxSelect !== null && $chosen > $this->maxSelect) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                sprintf('Modifier group "%s" allows at most %d selections', $this->name, $this->maxSelect),
                [[
                    'field' => $field,
                    'message' => sprintf('"%s" chỉ được chọn tối đa %d mục.', $this->name, $this->maxSelect),
                ]],
            );
        }

        foreach ($optionIds as $optionId) {
            $option = $this->option($optionId);

            // Unreachable when the caller has already split by group, which
            // it does by looking each id up here - but a group that priced an
            // option it does not own would be a silent overcharge, so it is
            // refused rather than assumed.
            if ($option === null) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    sprintf('Option %s does not belong to modifier group "%s"', $optionId, $this->name),
                    [['field' => $field, 'message' => 'Tuỳ chọn không hợp lệ.']],
                );
            }

            if (! $option->isSelectable) {
                throw new BusinessRuleViolation(
                    ErrorCode::OutOfStock,
                    sprintf('Modifier option "%s" is not available', $option->name),
                    [[
                        'field' => $field,
                        'message' => sprintf('"%s" hiện đã hết, vui lòng chọn lại.', $option->name),
                    ]],
                );
            }
        }
    }
}
