<?php

/**
 * What a plugin's own admin page is asked with: the person who opened it, their
 * language, and the query the page was opened with. Core builds it; a plugin
 * reads it and never changes it.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * The person and query a plugin's own admin page is asked with.
 *
 * @since 1.21.0
 */
final readonly class PageRequest
{
    /**
     * @param  array<string, mixed>  $query  the query string the page was opened with, as strings and lists
     *
     * @since 1.21.0
     */
    public function __construct(
        public string $personId,
        public string $locale,
        public array $query = [],
    ) {}
}
