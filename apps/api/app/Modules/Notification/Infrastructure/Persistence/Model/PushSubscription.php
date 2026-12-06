<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Persistence\Model;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Row mapper for `push_subscriptions`.
 *
 * @property string $id
 * @property string $store_id
 * @property string $audience
 * @property string|null $user_id
 * @property string|null $order_id
 * @property string $scope_key
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $public_key
 * @property string $auth_token
 */
final class PushSubscription extends Model
{
    use HasUuids;

    protected $table = 'push_subscriptions';

    protected $fillable = [
        'store_id', 'audience', 'user_id', 'order_id', 'scope_key',
        'endpoint', 'endpoint_hash', 'public_key', 'auth_token',
    ];
}
