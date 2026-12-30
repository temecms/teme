<?php

/**
 * What the site answers a reader at one of its own addresses.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Site;

/**
 * What the site answers a reader at one of its own addresses.
 *
 * @since 1.42.0
 */
final readonly class AddressAnswer
{
    /**
     * A page answers.
     *
     * @since 1.42.0
     */
    public const string PAGE = 'page';

    /**
     * Readers are sent on to $location.
     *
     * @since 1.42.0
     */
    public const string REDIRECT = 'redirect';

    /**
     * Nothing is there.
     *
     * @since 1.42.0
     */
    public const string NOTHING = 'nothing';

    /**
     * Teme can't say without being asked over the network: a file, a feed, or
     * an address a plugin or the server answers. Never take it for a broken one.
     *
     * @since 1.42.0
     */
    public const string UNKNOWN = 'unknown';

    /**
     * @param  string  $by  PAGE, REDIRECT, NOTHING or UNKNOWN
     * @param  int|null  $status  the HTTP status, such as 200, 301, 404 or 410; null when unknown
     * @param  string|null  $location  where readers are sent, absolute; null when they aren't
     *
     * @since 1.42.0
     */
    public function __construct(
        public string $by,
        public ?int $status = null,
        public ?string $location = null,
    ) {}
}
