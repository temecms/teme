<?php

/**
 * A published public item's body for a plugin granted content.read, given
 * beside ContentReader to the same plugins.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * A published public item's body for a plugin granted content.read, given
 * beside ContentReader and ItemCardReader to the same plugins.
 *
 * @since 1.11.0
 */
interface ItemBodyReader
{
    /**
     * A published, public item's body: the document and fields of its
     * published revision, never a draft, a later working copy, a private,
     * password-protected, scheduled or trashed item. Refused when the body
     * is larger than one read may carry. Never needs a person.
     *
     * @throws ReadRefused when the item isn't a published public item, or its body is too large to read in one piece
     *
     * @since 1.11.0
     */
    public function body(string $itemId): ItemBody;
}
