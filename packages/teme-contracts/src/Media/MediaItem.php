<?php

/**
 * One file of the media library as MediaReader gives it: what a hook tells of
 * it, and the words that describe it.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

use DateTimeImmutable;

/**
 * One file of the media library as MediaReader gives it: what a hook tells
 * of it, and the words that describe it. Its address isn't among them: a
 * file no page shows is private.
 *
 * @since 1.42.0
 */
final readonly class MediaItem
{
    /**
     * @param  MediaRef  $file  its ID, kind, type, names and size
     * @param  string|null  $alt  what it shows, for people who can't see it
     * @param  string|null  $caption  the words shown under it
     * @param  string|null  $credit  who made it
     * @param  string|null  $licence  the terms it may be used under
     * @param  DateTimeImmutable  $addedAt  when it was added, in UTC
     * @param  DateTimeImmutable  $changedAt  when it or its words last changed, in UTC
     *
     * @since 1.42.0
     */
    public function __construct(
        public MediaRef $file,
        public ?string $alt,
        public ?string $caption,
        public ?string $credit,
        public ?string $licence,
        public DateTimeImmutable $addedAt,
        public DateTimeImmutable $changedAt,
    ) {}
}
