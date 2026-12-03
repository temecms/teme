<?php

/**
 * The host, or the driver's own guard in front of it, refused a step of an update.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

use RuntimeException;

/**
 * The host, or the driver's own guard in front of it, refused a step of an update. The message is a sentence
 * people read, in Teme's own words, never the host's text and never a token. A driver that changed something
 * before refusing puts it back and throws a plain refusal; one that has asked the host to deploy throws
 * `afterAsking()`.
 *
 * @since 1.10.0
 */
final class PlatformRefused extends RuntimeException
{
    /**
     * @param  bool  $asked  whether the host may already have been asked to deploy, so the site has to be switched back
     *
     * @since 1.10.0
     */
    public function __construct(string $message = '', public readonly bool $asked = false)
    {
        parent::__construct($message);
    }

    /**
     * A refusal after the host was asked to deploy: the old release is put back, as for any failed update. A
     * refusal before that leaves the host as it was and ends the update.
     *
     * @since 1.10.0
     */
    public static function afterAsking(string $message): self
    {
        return new self($message, true);
    }
}
