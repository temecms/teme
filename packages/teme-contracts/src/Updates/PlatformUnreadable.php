<?php

/**
 * The host couldn't be read just now.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

use RuntimeException;

/**
 * The host refused a read the updater makes while watching an update. A refused read counts for nothing that pass:
 * it never starts a switch back on its own, and the step's own time limit decides.
 *
 * @since 1.10.0
 */
final class PlatformUnreadable extends RuntimeException
{
    /**
     * Wraps a refusal as an unreadable host, keeping its sentence.
     *
     * @since 1.10.0
     */
    public static function from(PlatformRefused $refused): self
    {
        return new self($refused->getMessage(), 0, $refused);
    }
}
