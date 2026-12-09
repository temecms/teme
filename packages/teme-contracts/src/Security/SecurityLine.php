<?php

/**
 * One line a plugin wrote into the security log, as the plugin reads it back.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Security;

use DateTimeImmutable;

/**
 * One line a plugin wrote into the security log with SecurityLines.
 *
 * @since 1.22.0
 */
final readonly class SecurityLine
{
    /**
     * @param  string  $kind  the kind the plugin declared
     * @param  string  $text  the line's text, as written
     * @param  string|null  $address  the IP address the line is about, if it named one
     * @param  string|null  $personId  the account the line is about, if it named one
     * @param  DateTimeImmutable  $at  when it was written
     *
     * @since 1.22.0
     */
    public function __construct(
        public string $kind,
        public string $text,
        public ?string $address,
        public ?string $personId,
        public DateTimeImmutable $at,
    ) {}
}
