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

use Teme\Contracts\Taxonomy\TermRef;

/**
 * A published public item's body for a plugin granted content.read: the
 * published revision's document and fields, by handle, and its terms and
 * credits as its page shows them. Nothing about the item's draft or its
 * working copy.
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
     * @param  array<string, list<TermRef>>  $terms  what it is filed under as readers see it, by taxonomy, in the order the item keeps
     * @param  list<ItemCredit>  $credits  the people its page credits, in order, someone with no account too
     *
     * @since 1.11.0
     * @since 1.27.0 Takes $own.
     * @since 1.42.0 Takes $terms and $credits.
     */
    public function __construct(
        public ItemRef $item,
        public string $revisionId,
        public array $document,
        public array $fields,
        public array $own = [],
        public array $terms = [],
        public array $credits = [],
    ) {}
}
