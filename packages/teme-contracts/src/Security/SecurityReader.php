<?php

/**
 * Reads back a plugin's own lines in the security log and what its own rules did.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Security;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Reads back what the plugin put in the security log and what its own rule
 * set did, given with security.read. It never reads another plugin's lines
 * or any line Teme wrote, such as who signed in.
 *
 * @since 1.22.0
 */
interface SecurityReader
{
    /** The most lines one read returns. @since 1.22.0 */
    public const int MOST_LINES = 500;

    /** The most addresses one gateCounts() read returns. @since 1.22.0 */
    public const int MOST_COUNTS = 1000;

    /**
     * The plugin's own lines since a time, newest first.
     *
     * @param  string|null  $kind  only lines of this kind, or null for every kind
     * @param  int  $limit  1 to MOST_LINES
     *
     * @return list<SecurityLine>
     *
     * @throws InvalidArgumentException for a limit outside 1 to 500
     *
     * @since 1.22.0
     */
    public function ownLines(?string $kind, DateTimeImmutable $since, int $limit = 100): array;

    /**
     * What the plugin's own rule set refused and watched since a time, by
     * address, the busiest first, at most MOST_COUNTS addresses. Counts are
     * kept by the hour, so a time is read to the hour before it.
     *
     * @return list<GateCount>
     *
     * @since 1.22.0
     */
    public function gateCounts(DateTimeImmutable $since): array;
}
