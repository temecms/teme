<?php

/**
 * Reads the item a tool was asked about, for both of Teme SEO's tools.
 *
 * @package teme/seo
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Tools;

use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Tools\ToolCall;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Seo\Keywords\Keyword;

final class ItemToWorkOn
{
    /**
     * Returns the item's latest draft, as the person the call acts for.
     *
     * @throws ToolRefused when they may not edit it, or its type has no target keyword
     */
    public static function read(ContentReader $reader, ToolCall $call): ItemSnapshot
    {
        try {
            $draft = $reader->draft((string) $call->input['item'], $call->personId);
        } catch (ReadRefused $refused) {
            throw new ToolRefused($refused->getMessage(), previous: $refused);
        }

        if (! in_array($draft->item->type, Keyword::TYPES, true)) {
            throw new ToolRefused(__('Only posts and pages have a target keyword.'));
        }

        return $draft;
    }
}
