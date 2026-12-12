<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain\ValueObject;

/**
 * One notification as it appears on a phone.
 *
 * It is read on a lock screen, so it carries an order code and nothing that
 * identifies a person.
 */
final readonly class PushMessage
{
    public function __construct(
        public string $title,
        public string $body,
        /** Relative to the app's own root, which differs between the two apps. */
        public string $path,
        /** A later message with the same tag replaces the earlier one. */
        public string $tag,
    ) {}

    /** @return array{title: string, body: string, path: string, tag: string} */
    public function toArray(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'path' => $this->path, 'tag' => $this->tag];
    }
}
