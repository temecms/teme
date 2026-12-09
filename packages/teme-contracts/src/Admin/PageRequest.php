<?php

/**
 * What a plugin's own admin page is asked with: the person who opened it, their
 * language, and the query the page was opened with. Core builds it; a plugin
 * reads it and never changes it.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * The person and query a plugin's own admin page is asked with.
 *
 * @since next
 */
final readonly class PageRequest
{
    /**
     * @param  array<string, mixed>  $query  the query string the page was opened with, as strings and lists
     *
     * @since next
     */
    public function __construct(
        public string $personId,
        public string $locale,
        public array $query = [],
    ) {}
}
