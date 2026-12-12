<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enum;

/**
 * What kind of thing is being stocked.
 *
 * The distinction that matters most is RAW versus SEMI_FINISHED: a
 * semi-finished item (pâté, roast pork, chả ốc) is produced by a recipe from
 * other ingredients, so its cost comes from a production batch rather than
 * from a purchase price. Packaging and consumables are stocked and costed the
 * same way as raw goods but are not food, which reporting will want to split.
 */
enum IngredientType: string
{
    case Raw = 'RAW';
    case SemiFinished = 'SEMI_FINISHED';
    case Finished = 'FINISHED';
    case Seasoning = 'SEASONING';
    case Packaging = 'PACKAGING';
    case Consumable = 'CONSUMABLE';
}
