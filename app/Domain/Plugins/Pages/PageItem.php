<?php

/**
 * Whether a person may have a plugin's page read or act on the item open in
 * the editor (issue 1362): only one they may edit.
 *
 * @package Teme
 * @since   2.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Pages;

use App\Domain\Contents\Models\Content;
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
}
