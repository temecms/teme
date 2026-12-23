<?php

/**
 * What a plugin asks ContentWriter::create() to make: a draft of this type
 * with this title, body, fields and terms, and when given its slug, the people
 * it credits and the item it is a translation of.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use Teme\Contracts\Media\MediaRef;

/**
 * What a plugin asks ContentWriter::create() to make: a draft of this type
 * with this title, body, fields and terms, and when given its slug, the
 * people it credits and the item it is a translation of.
 *
 * @since 1.0.0
 */
final readonly class NewItem
{
    /**
     * @param  array<string, mixed>  $body  a Tiptap document (`type: doc`)
     * @param  array<string, mixed>  $fields  by field handle
     * @param  array<string, list<string>>  $terms  term slugs or names by taxonomy
     * @param  string|null  $slug  the last part of its address; null makes one from the title
     * @param  string|null  $translationOf  an existing item's ID, in another language, this is a version of
     * @param  list<string>  $credits  account IDs to credit, in order; empty credits the acting person
     * @param  MediaRef|string|null  $featuredImage  a media item, or its ID
     * @param  bool  $intoReview  true puts the new draft straight into review, as a person submitting it for review would; false leaves a draft
     * @param  array<string, mixed>  $own  the plugin's own values by its field keys (its `searchSection`), as ItemChanges takes them
     * @param  bool  $private  true makes it private: only people signed in who may read it see it, once it is published
     *
     * @since 1.0.0
     * @since 1.11.0 Takes $intoReview.
     * @since 1.30.0 Takes $own and $private, and a media ID as $featuredImage.
     */
    public function __construct(
        public string $type,
        public string $title,
        public array $body,
        public array $fields = [],
        public array $terms = [],
        public MediaRef|string|null $featuredImage = null,
        public ?string $language = null,
        public ?string $slug = null,
        public ?string $translationOf = null,
        public array $credits = [],
        public bool $intoReview = false,
        public array $own = [],
        public bool $private = false,
    ) {}
}
