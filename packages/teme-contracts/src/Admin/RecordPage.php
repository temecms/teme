<?php

/**
 * One page of a plugin's records for a file export: each record's natural
 * key and its stored values, and where the next page starts.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

use InvalidArgumentException;

/**
 * One page of a plugin's records for an export (issue 966). The key is the
 * natural key the record declares in its `transfer` entry, such as a
 * redirect's path; the values are the record's stored values by field key,
 * the way PluginArea::values() gives them. `next` is the cursor for the
 * following page, or null on the last page.
 *
 * @since 1.21.0
 */
final readonly class RecordPage
{
    /**
     * @param  list<array{key: string, values: array<string, mixed>}>  $items
     *
     * @throws InvalidArgumentException for more than 500 items or an empty cursor
     *
     * @since 1.21.0
     */
    public function __construct(
        public array $items,
        public ?string $next = null,
    ) {
        if (count($items) > 500) {
            throw new InvalidArgumentException('A page holds at most 500 records.');
        }

        if ($next === '') {
            throw new InvalidArgumentException('A cursor can’t be empty; give null for the last page.');
        }
    }
}
