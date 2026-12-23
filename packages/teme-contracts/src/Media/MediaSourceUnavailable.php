<?php

/**
 * Thrown by a media source that can’t answer now, for a reason it expects.
 *
 * @package Teme
 * @since   1.30.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

use RuntimeException;

/**
 * Thrown by a media source's search() or pick() when it can't answer now for
 * a reason it expects, such as a key that isn't set or a daily limit that is
 * reached. The person reads the message in the tab, and nothing is recorded
 * as a fault.
 *
 * @since 1.30.0
 */
final class MediaSourceUnavailable extends RuntimeException
{
    /**
     * @param  string  $message  one plain sentence for the person, such as "Add an API key before you search."
     * @param  bool  $inSettings  the plugin's settings put it right, so someone who may manage plugins is given a link to them
     *
     * @since 1.30.0
     */
    public function __construct(string $message, public readonly bool $inSettings = false)
    {
        parent::__construct($message);
    }
}
