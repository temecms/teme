<?php

/**
 * Whether a person may have a plugin's page read or act on the item open in
 * the editor, or the file whose details are open (issue 1362): an item only
 * when they may edit it, a file when it is in the library, which everyone who
 * writes may read.
 *
 * @package Teme
 * @since   2.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Contents\Models\Content;
use App\Domain\Media\Models\Media;
use App\Models\User;
use Illuminate\Support\Str;

final class PageItem
{
    /**
     * Returns whether this item exists and this person may edit it.
     */
    public static function open(string $itemId, ?User $person): bool
    {
        $content = Str::isUlid($itemId) ? Content::query()->find($itemId) : null;

        return $content !== null && $person?->can('update', $content) === true;
    }

    /**
     * Returns whether this file is in the library.
     *
     * @since 2.11.0
     */
    public static function file(string $mediaId): bool
    {
        return Str::isUlid($mediaId) && Media::query()->whereKey($mediaId)->exists();
    }
}
