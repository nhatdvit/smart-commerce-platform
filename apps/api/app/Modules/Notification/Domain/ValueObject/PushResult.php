<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain\ValueObject;

final readonly class PushResult
{
    /** @param list<string> $goneEndpoints  Subscriptions the push service says no longer exist. */
    public function __construct(
        public int $delivered,
        public int $failed,
        public array $goneEndpoints = [],
    ) {}
}
