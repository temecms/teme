<?php

/**
 * One item in a listing, from its published revision: its title and address,
 * the excerpt someone wrote, its kicker, its authors, when it was published
 * and that date to show, its featured image, and its fields.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

use Closure;
use DateTimeImmutable;

/**
 * One item in a listing, from its published revision: its title and
 * address, the excerpt someone wrote, its kicker, its authors, when it was
 * published and that date to show, its featured image, and its fields.
 */
final readonly class ListingItem
{
    /**
     * @param  string  $title  the item's published title
     * @param  string  $url  the item's address, site-relative
     * @param  string|null  $standfirst  the excerpt someone wrote; null for none, and for a protected item
     * @param  TermLink|null  $kicker  the item's kicker, as its article shows it
     * @param  list<Person>  $authors  The people the item credits, its bylines, in order, the main one first; none when it credits no one. A person need not have an account here.
     * @param  DateTimeImmutable  $published  when it was published, in the site's time zone
     * @param  string  $publishedText  the publication date as words, in the item's language
     * @param  ImageRef|null  $image  its featured image; null for none, and for a protected item
     * @param  string  $type  the item's content type key
     * @param  array<string, FieldView>  $fieldViews  its published fields as a template draws them, by handle; none for a protected item
     * @param  int|null  $readingMinutes  the minutes its body takes to read, the estimate its article gives; null for a protected item
     * @param  Closure(): ?string|null  $opening  reads the item's opening words; null for a protected item
     * @param  list<TermLink>  $tags  the terms in the item's type's flat taxonomies, as its article's `$tags` are, in the item's order; none for none
     * @param  DateTimeImmutable|null  $updated  when it was last changed, in the site's time zone, only when that is at least a day after it was published, as its article's `$updated` is; null otherwise, and for a protected item
     * @param  string|null  $updatedText  the updated date as words, in the item's language; null when `$updated` is
     */
    public function __construct(
        public string $title,
        public string $url,
        public ?string $standfirst,
        public ?TermLink $kicker,
        public array $authors,
        public DateTimeImmutable $published,
        public string $publishedText,
        public ?ImageRef $image,
        public string $type = '',
        public array $fieldViews = [],
        public ?int $readingMinutes = null,
        public array $tags = [],
        private ?Closure $opening = null,
        public ?DateTimeImmutable $updated = null,
        public ?string $updatedText = null,
    ) {}

    /**
     * The item's opening words, as plain text cut at the end of a sentence
     * or at about 200 characters (issue 1406): for a list to show where
     * `$standfirst` is null. Nobody wrote them as a summary, so say nothing
     * that would call them one. Read when first asked for; null for a
     * protected item, and for one with no text.
     *
     * @since 3.1.0
     */
    public function opening(): ?string
    {
        return $this->opening === null ? null : ($this->opening)();
    }

    /**
     * One of the item's fields by its handle, as a FieldView that prints as
     * its text; null for a handle its type doesn't have, and for every
     * handle on a protected item's card. Nothing is read here.
     */
    public function field(string $handle): ?FieldView
    {
        return $this->fieldViews[$handle] ?? null;
    }
}
