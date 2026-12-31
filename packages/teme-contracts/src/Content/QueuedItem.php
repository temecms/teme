<?php

/**
 * One unpublished item in ContentReader::queue(): the item, whose status says
 * where it waits, and when it is scheduled for.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use DateTimeImmutable;

/**
 * One unpublished item in ContentReader::queue(): the item, whose status
 * says where it waits, and when it is scheduled for.
 *
 * @since 1.0.0
 */
final readonly class QueuedItem
{
    /**
     * @param  DateTimeImmutable|null  $scheduledFor  when it is scheduled to publish, in UTC; null when it isn't scheduled
     * @param  string|null  $stage  the editorial stage a draft is in, `{code}:{key}`; null for none
     *
     * @since 1.0.0
     * @since 1.42.0 Holds $stage.
     */
    public function __construct(
        public ItemRef $item,
        public ?DateTimeImmutable $scheduledFor,
        public ?string $stage = null,
    ) {}
}
