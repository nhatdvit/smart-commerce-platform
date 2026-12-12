<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\DTO;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;

/**
 * A modifier group write as the caller asked for it.
 *
 * Note what is NOT here: an `isRequired` flag. "Bắt buộc" is
 * `minSelect >= 1`, and a second way to say it would eventually disagree
 * with the first - see {@see \App\Modules\Catalog\Domain\Entity\ModifierGroup}.
 * The admin form offers a tick box and maps it to the number, which is the
 * right place for that translation.
 */
final readonly class ModifierGroupInput
{
    /** @param  list<ModifierOptionInput>  $options */
    public function __construct(
        public string $name,
        public CatalogStatus $status,
        public array $options,
        public ?string $helpText = null,
        public int $minSelect = 0,
        public ?int $maxSelect = null,
        public int $sortOrder = 0,
    ) {}
}
