<?php

declare(strict_types=1);

namespace App\Modules\Store\Application\DTO;

/**
 * The shop's public contact details, as the operator typed them.
 *
 * Every field is nullable and every field is always present: this is a whole
 * replacement of the profile, not a patch. A shop that deletes its TikTok
 * sends `tiktok_url: null` and the column is cleared - there is no way to
 * express "leave this one alone", because a form that shows all nine boxes
 * and submits all nine has no use for one.
 *
 * `name` is not here. Renaming a store is a different decision from recording
 * how to reach it (it is in the order snapshots, the audit trail and every
 * receipt already printed), so it stays out of a form a shop edits weekly.
 */
final readonly class StoreProfileInput
{
    public function __construct(
        public ?string $phone,
        public ?string $email,
        public ?string $address,
        /** How to find the place once you are on the street; never a link. */
        public ?string $addressNote,
        public ?string $facebookUrl,
        public ?string $zaloUrl,
        public ?string $tiktokUrl,
        public ?string $instagramUrl,
        public ?string $youtubeUrl,
    ) {}
}
