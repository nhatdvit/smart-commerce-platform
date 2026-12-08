<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\DTO;

/** One requested line, before it is checked against the live menu. */
final readonly class CreateOrderLineInput
{
    /**
     * @param  list<string>  $modifierOptionIds  the toppings chosen for this
     *                                           line. Ids only: what they are called and what they cost is read
     *                                           from the server's own data, never from the client (CLAUDE.md
     *                                           section 6). The same dish with two different selections is two
     *                                           different lines, which is why this sits on the line rather than
     *                                           on the order.
     */
    public function __construct(
        public string $menuItemId,
        public int $quantity,
        public ?string $note,
        public array $modifierOptionIds = [],
    ) {}
}
