<?php

declare(strict_types=1);

namespace App\Modules\Store\Infrastructure\Persistence\Model;

use App\Modules\Store\Domain\Enum\StoreStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A selling location.
 *
 * The timezone is per store and is the only correct basis for evaluating
 * opening hours, menu schedules and daily quotas. Timestamps are stored in UTC
 * (CLAUDE.md section 6).
 *
 * The contact columns below are the shop's own public details, kept here
 * rather than in `store_settings`: a customer reads them, and they belong
 * beside the name and the address that are already public. Every `*_url` is
 * an absolute http(s) URL or NULL - the database refuses anything else, so a
 * storefront may render one as an `href` without re-checking the scheme (see
 * 2026_12_06_000300_add_contact_channels_to_stores.php).
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $slug
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $address_note
 * @property string|null $facebook_url
 * @property string|null $zalo_url
 * @property string|null $tiktok_url
 * @property string|null $instagram_url
 * @property string|null $youtube_url
 * @property string $timezone
 * @property StoreStatus $status
 */
final class Store extends Model
{
    /** @use HasFactory<\Database\Factories\StoreFactory> */
    use HasFactory, HasUuids;

    protected $table = 'stores';

    protected $fillable = [
        'code',
        'name',
        'slug',
        'phone',
        'email',
        'address',
        'address_note',
        'facebook_url',
        'zalo_url',
        'tiktok_url',
        'instagram_url',
        'youtube_url',
        'timezone',
        'status',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return HasOne<StoreSetting, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(StoreSetting::class);
    }

    /** @return HasMany<StoreHour, $this> */
    public function hours(): HasMany
    {
        return $this->hasMany(StoreHour::class);
    }

    /** @return HasMany<StoreClosure, $this> */
    public function closures(): HasMany
    {
        return $this->hasMany(StoreClosure::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => StoreStatus::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
