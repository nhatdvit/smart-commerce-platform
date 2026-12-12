<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain\Contract;

use App\Modules\Notification\Domain\ValueObject\PushDevice;
use App\Modules\Notification\Domain\ValueObject\PushMessage;
use App\Modules\Notification\Domain\ValueObject\PushResult;

interface PushSender
{
    /** False until the server has its key pair; nothing is offered or sent without it. */
    public function isConfigured(): bool;

    /** @param list<PushDevice> $devices */
    public function send(array $devices, PushMessage $message): PushResult;
}
