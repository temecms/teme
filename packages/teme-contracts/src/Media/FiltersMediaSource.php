<?php

/**
 * A media source whose search the person can narrow.
 *
 * @package Teme
 * @since   1.30.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

/**
 * A media source whose search the person can narrow with the filters its
 * manifest declares (`contributes.mediaSources[].filters`), such as the
 * picture's shape or its licence. Teme draws them beside the search box and
 * calls this instead of search().
 *
 * @since 1.30.0
 */
interface FiltersMediaSource extends MediaSource
{
    /**
     * One page of what matches the words and the filters, counting pages
     * from 1.
     *
     * @param  array<string, string>  $filters  the values chosen, by filter ID: only declared filters and their declared values, and none left at its first choice
     *
     * @since 1.30.0
     */
    public function searchFiltered(string $query, int $page, array $filters): MediaSourcePage;
}
