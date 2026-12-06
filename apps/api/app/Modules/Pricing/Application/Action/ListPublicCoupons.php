<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Application\Action;

use App\Modules\Pricing\Domain\Contract\CouponRepository;
use App\Modules\Pricing\Domain\Entity\Coupon;
use DateTimeImmutable;

/**
 * The codes a store advertises to anyone, usable right now.
 *
 * Two filters, and they are separate on purpose. `is_public` is what the
 * operator decided: a code sent to one customer, or printed for one street,
 * is never listed however valid it is. Availability is what the clock and the
 * counter say: a code that would refuse itself at checkout has no business
 * being offered, because the customer would only find out after typing it.
 *
 * Transport-free (CLAUDE.md section 3), so the same use case answers the
 * storefront today and a future AI tool without either one re-deriving the
 * rule.
 */
final readonly class ListPublicCoupons
{
    /**
     * A storefront tab, not a catalogue: more than this and the screen is
     * unreadable anyway. The cap is here rather than in the controller so
     * every caller gets the same bounded answer.
     */
    public const int MAX_ITEMS = 24;

    public function __construct(private CouponRepository $coupons) {}

    /** @return list<Coupon> */
    public function handle(string $storeId, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable;

        // Asks for more rows than it will return: some of the advertised,
        // switched-on codes are expired or exhausted, and only the entity can
        // say which.
        $advertised = $this->coupons->listAdvertised($storeId, self::MAX_ITEMS * 2);

        $listable = array_values(array_filter(
            $advertised,
            static fn (Coupon $coupon): bool => $coupon->isListableAt($now),
        ));

        return array_slice($listable, 0, self::MAX_ITEMS);
    }
}
