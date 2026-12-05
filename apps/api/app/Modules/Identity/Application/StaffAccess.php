<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Application\Contract\ChecksStorePermissions;
use App\Modules\Identity\Infrastructure\Persistence\Model\User;

/**
 * Answers a permission question about accounts that are not making a request,
 * for work done in the background on their behalf.
 */
final readonly class StaffAccess
{
    public function __construct(private ChecksStorePermissions $permissions) {}

    /**
     * @param  list<string>  $userIds
     * @return list<string> those who hold the permission in this store right now
     */
    public function usersAllowed(array $userIds, string $permission, string $storeId): array
    {
        if ($userIds === []) {
            return [];
        }

        $allowed = [];

        foreach (User::query()->whereIn('id', array_values(array_unique($userIds)))->get() as $user) {
            if ($this->permissions->allows($user, $permission, $storeId)) {
                $allowed[] = (string) $user->id;
            }
        }

        return $allowed;
    }
}
