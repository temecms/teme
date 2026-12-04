<?php

/**
 * A cookie a plugin's public route sets on its answer.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Routes;

/**
 * A cookie a plugin's public route sets on its answer. Its name starts with
 * the plugin's code and an underscore, such as `myplugin_seen`; Teme drops
 * any other. Teme always sends it secure and http-only, so a page's scripts
 * never read it, and never on an answer the page cache keeps.
 *
 * @since 1.11.0
 */
final readonly class PublicCookie
{
    /** The same-site values a cookie may carry. @since 1.11.0 */
    public const array SAME_SITE = ['lax', 'strict'];

    /**
     * @param  string  $name  the plugin's code, an underscore, then letters, digits, `-` or `_`
     * @param  string  $value  at most 1,024 characters
     * @param  int  $seconds  how long it lasts; 0 until the browser closes, at most 30 days
     * @param  string  $sameSite  `lax` or `strict`
     *
     * @since 1.11.0
     */
    public function __construct(
        public string $name,
        public string $value,
        public int $seconds = 0,
        public string $sameSite = 'lax',
    ) {}
}
