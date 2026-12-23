<?php

/**
 * Which unpublished items ContentReader::queue() lists, and from where.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use DateTimeImmutable;

/**
 * Which unpublished items ContentReader::queue() lists, and from where.
 *
 * @since 1.0.0
 */
final readonly class QueueQuery
{
    /**
     * @param  list<string>  $statuses  any of draft, review and scheduled
     * @param  list<string>  $types  content-type keys, at most 10; empty for every type
     * @param  string|null  $after  the cursor QueuePage gave; null for the first page
     * @param  int  $limit  1 to 200
     * @param  DateTimeImmutable|null  $scheduledFrom  the earliest time an item is scheduled for, inclusive; null for no lower bound
     * @param  DateTimeImmutable|null  $scheduledTo  the latest time an item is scheduled for, inclusive; null for no upper bound
     * @param  string|null  $search  up to five words, each of which the title must contain, in any case; at most 100 characters
     * @param  string  $sort  'id' lists oldest first; 'scheduledFor' lists the scheduled items soonest first, leaving out any with no schedule
     * @param  bool  $descending  lists the other way round: newest first, or furthest scheduled first
     * @param  bool|null  $submissions  true lists only what visitors sent, false leaves it out; null lists both
     *
     * @since 1.0.0
     * @since 1.11.0 Takes $scheduledFrom, $scheduledTo, $search and $sort.
     * @since 1.30.0 Takes $descending and $submissions.
     */
    public function __construct(
        public array $statuses = ['draft', 'review', 'scheduled'],
        public array $types = [],
        public ?string $after = null,
        public int $limit = 100,
        public ?DateTimeImmutable $scheduledFrom = null,
        public ?DateTimeImmutable $scheduledTo = null,
        public ?string $search = null,
        public string $sort = 'id',
        public bool $descending = false,
        public ?bool $submissions = null,
    ) {}
}
