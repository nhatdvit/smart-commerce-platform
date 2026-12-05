<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObject;

/**
 * A human-entered name, and the one way two of them are compared.
 *
 * Shared rather than owned by a module because products, categories and menus
 * all need the same answer to "is this the same name?", and two modules
 * answering it differently would be a bug nobody could see.
 *
 * Both halves live together because they have to agree: the stored key IS the
 * comparison, so a name can never pass an application check and then collide
 * in the database, or the reverse.
 *
 * Why a key at all, rather than `lower(name)` in SQL: MariaDB indexes no
 * expression, so a rule built on `lower(name)` would need a stored generated
 * column of its own - the workaround `users.email_lower` already uses - and
 * the fold would then be the collation's, not the application's. Here
 * mb_strtolower matches the admin form's `toLocaleLowerCase('vi')` exactly,
 * and the normalisation above also collapses whitespace, which no collation
 * does. utf8mb4_unicode_ci would fold the case correctly on its own; the key
 * is what keeps the form, the backend and the index on one rule rather than
 * three that merely happen to agree today.
 */
final readonly class DisplayName
{
    /** Collapses the whitespace a pasted name usually carries. */
    public static function normalise(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /** The comparison key: tidied, then case-folded across the whole alphabet. */
    public static function key(string $name): string
    {
        return mb_strtolower(self::normalise($name), 'UTF-8');
    }
}
