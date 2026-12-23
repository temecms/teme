<?php

/**
 * A published public item's body for a plugin granted content.read: its
 * published revision's document and fields, never a draft's.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * A published public item's body for a plugin granted content.read: the
 * published revision's document and fields, by handle. Nothing about the
 * item's draft, its working copy or its owner.
 *
 * @since 1.11.0
 */
final readonly class ItemBody
{
    /**
     * @param  string  $revisionId  the published revision's ID
     * @param  array<string, mixed>  $document  the published Tiptap document (`type: doc`)
     * @param  array<string, mixed>  $fields  the published fields, by field handle
     * @param  array<string, mixed>  $own  the plugin's own published values on it, by the keys of the fields it declares under `searchSection`, never another plugin's. @since 1.27.0
     *
     * @since 1.11.0
     * @since 1.27.0 Takes $own.
     */
    public function __construct(
        public ItemRef $item,
        public string $revisionId,
        public array $document,
        public array $fields,
        public array $own = [],
    ) {}
}
