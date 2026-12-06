<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain\ValueObject;

/** What a browser hands over so a message can reach it. */
final readonly class PushDevice
{
    public function __construct(
        public string $endpoint,
        public string $publicKey,
        public string $authToken,
        /** The staff account it was registered by; null for a customer. */
        public ?string $userId = null,
    ) {}
}
