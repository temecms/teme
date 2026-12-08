<?php

/**
 * A source of media a plugin offers as a tab in the media picker, such as a stock library.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

/**
 * A source of media a plugin offers as a tab in the media picker, such as a
 * stock library. Teme draws the tab, fetches the thumbnails itself and
 * brings the chosen file into the library: the editor's browser never
 * contacts the outside service. Search has 3 seconds and pick has 10.
 *
 * @since 1.20.0
 */
interface MediaSource
{
    /**
     * One page of what matches the words, counting pages from 1.
     *
     * @since 1.20.0
     */
    public function search(string $query, int $page): MediaSourcePage;

    /**
     * The file behind one of the items search gave, and the details to keep with it.
     *
     * @since 1.20.0
     */
    public function pick(string $id): MediaSourcePick;
}
