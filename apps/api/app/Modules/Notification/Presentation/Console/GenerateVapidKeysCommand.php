<?php

declare(strict_types=1);

namespace App\Modules\Notification\Presentation\Console;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Prints a new key pair for `.env`. Run once per deployment: replacing the
 * keys silently invalidates every device already registered.
 */
final class GenerateVapidKeysCommand extends Command
{
    protected $signature = 'push:vapid-keys';

    protected $description = 'Generate a VAPID key pair for Web Push';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->line('WEBPUSH_VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('WEBPUSH_VAPID_PRIVATE_KEY='.$keys['privateKey']);

        return self::SUCCESS;
    }
}
