<?php

/**
 * One page of the site's writers.
 *
 * @package Teme
 * @since   1.36.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\People;

/**
 * One page of the site's writers.
 *
 * @since 1.36.0
 */
final readonly class WriterProfilePage
{
    /**
     * @param  list<WriterProfile>  $writers
     * @param  string|null  $next  the cursor for the next page; null on the last page
     *
     * @since 1.36.0
     */
    public function __construct(
        public array $writers,
        public ?string $next,
    ) {}
}
