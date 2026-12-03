<?php

/**
 * A driver that checks its host before an update begins.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

/**
 * Implemented on the same class as UpdaterPlatform by a driver whose host holds something the updater must find as
 * it expects before it changes anything, such as the image a release is set to. Core asks after its own checks and
 * ends the request with the sentence, changing nothing.
 *
 * @since 1.10.0
 */
interface GuardsUpdate
{
    /**
     * Teme's own sentence when the host shouldn't be asked to move from this release to that one, or null.
     *
     * @throws PlatformRefused when the host refuses the read
     *
     * @since 1.10.0
     */
    public function refusal(string $from, string $to): ?string;

    /**
     * The sentence to say when this updater runs a different release from the one the request starts from, and the
     * host explains why, or null when it has nothing to add.
     *
     * @since 1.10.0
     */
    public function staleUpdater(string $from, string $running): ?string;
}
