<?php

/**
 * Which files MediaReader::list() answers, and from where.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

use DateTimeImmutable;

/**
 * Which files MediaReader::list() answers, and from where.
 *
 * @since 1.42.0
 */
final readonly class MediaQuery
{
    /**
     * @param  string|null  $kind  image, video, audio or document; null for every kind
     * @param  string|null  $search  words found together in the file name, title, alt text or caption, in any case; at most 100 characters
     * @param  DateTimeImmutable|null  $changedSince  only files added or changed at or after this moment, so a job can catch up
     * @param  string|null  $after  the cursor MediaPage gave; null for the first page
     * @param  int  $limit  1 to 200
     *
     * @since 1.42.0
     */
    public function __construct(
        public ?string $kind = null,
        public ?string $search = null,
        public ?DateTimeImmutable $changedSince = null,
        public ?string $after = null,
        public int $limit = 100,
    ) {}
}
