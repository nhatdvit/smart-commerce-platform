<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain\ValueObject;

enum Audience: string
{
    case Staff = 'STAFF';
    case Customer = 'CUSTOMER';
}
