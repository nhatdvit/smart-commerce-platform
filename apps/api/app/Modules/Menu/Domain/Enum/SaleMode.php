<?php

declare(strict_types=1);

namespace App\Modules\Menu\Domain\Enum;

/**
 * How a dish on the menu is sold.
 *
 * `Today` is the breakfast tray: made this morning, counted in portions, sold
 * until it is empty. `Preorder` is made for the customer who ordered it and
 * needs notice - chả ốc and chả tôm are on sale every day of the year, but not
 * for this morning.
 *
 * The distinction decides three different things, which is why it is one enum
 * rather than three flags: whether portions are counted, whether the storefront
 * shows the dish under "hôm nay" or "đặt trước", and whether checkout demands a
 * collection date.
 */
enum SaleMode: string
{
    case Today = 'TODAY';
    case Preorder = 'PREORDER';

    /** Whether this dish is sold from a counted tray at all. */
    public function countsPortions(): bool
    {
        return $this === self::Today;
    }

    /** Whether an order for this dish has to name a collection date. */
    public function needsNotice(): bool
    {
        return $this === self::Preorder;
    }
}
