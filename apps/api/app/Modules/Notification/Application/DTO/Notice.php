<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application\DTO;

use App\Modules\Notification\Domain\ValueObject\Audience;
use App\Modules\Notification\Domain\ValueObject\PushMessage;

/** Who should hear what, for one thing that happened. */
final readonly class Notice
{
    public function __construct(
        public Audience $audience,
        public string $storeId,
        public string $scopeKey,
        public PushMessage $message,
    ) {}
}
