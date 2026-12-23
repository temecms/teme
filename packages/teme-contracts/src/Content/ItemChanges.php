<?php

/**
 * What a plugin asks ContentWriter::change() to save on an item's draft.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use Teme\Contracts\Media\MediaRef;

/**
 * What a plugin asks ContentWriter::change() to save on an item's draft.
 * Each null field leaves that part as it is.
 *
 * @since 1.0.0
 */
final readonly class ItemChanges
{
    /**
     * @param  array<string, mixed>|null  $body  a Tiptap document (`type: doc`), or null to leave it
     * @param  array<string, mixed>|null  $fields  by field handle, or null to leave them
     * @param  array<string, list<string>>|null  $terms  term slugs or names by taxonomy: each taxonomy named gets exactly these, an empty list clears it, and the others are left; or null to leave them all
     * @param  MediaRef|string|null  $featuredImage  a media item, or its ID, or null to leave it
     * @param  string|null  $slug  the last part of its address, or null to leave it
     * @param  list<string>|null  $credits  account IDs to credit, in order (empty credits its owner), or null to leave them
     * @param  array<string, mixed>|null  $own  the writing plugin's own values by its field keys (its `searchSection`): each key given is set, a key given null is cleared, the rest are left; or null to leave them all. Never another plugin's.
     * @param  bool|null  $private  true makes the item private, false makes a private one public again and leaves one behind a password, or null to leave it
     *
     * @since 1.0.0
     * @since 1.11.0 Takes $own.
     * @since 1.30.0 Takes $private, and a media ID as $featuredImage; $terms leaves the taxonomies it doesn't name.
     */
    public function __construct(
        public ?string $title = null,
        public ?array $body = null,
        public ?array $fields = null,
        public ?array $terms = null,
        public MediaRef|string|null $featuredImage = null,
        public ?string $slug = null,
        public ?array $credits = null,
        public ?array $own = null,
        public ?bool $private = null,
    ) {}
}
