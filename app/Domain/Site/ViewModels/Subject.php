<?php

/**
 * What a listing is about: a term, an author, a date, the latest posts at the
 * posts page (`posts`), or a search, with its title, a description and an
 * image; a term's also with its taxonomy, its parent and its children.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

use App\Domain\Site\Deferred;

/**
 * What a listing is about: a term, an author, a date, the latest posts at
 * the posts page (`posts`), or a search, with its title, a description and
 * an image; a term's also with its taxonomy, its parent and its children.
 */
final class Subject
{
    /**
     * @param  string  $kind  term, author, date, type, posts or search
     * @param  string  $title  the subject's heading
     * @param  string|null  $description  its description, or null
     * @param  ImageRef|null  $image  its image, or null
     * @param  string|null  $url  the subject's own address, site-relative: a term's, an author's or a date's first page
     * @param  string|null  $taxonomy  a term's taxonomy key; null for any other subject
     * @param  TermLink|null  $parent  a term's parent in a hierarchical taxonomy, whether or not it holds published items; null for a top term, a flat taxonomy's and any other subject
     * @param  list<TermLink>  $children  a term's children in a hierarchical taxonomy that hold at least one published item, by name, at most 100; none for any other subject
     * @param  string|null  $role  an author's role line, when they filled it; null for any other subject
     * @param  string|null  $coverage  an author's coverage line, when they filled it; null for any other subject
     * @param  list<ProfileLink>  $links  the links an author chose to show, at most six; none for any other subject
     * @param  int|null  $publishedCount  how many items an author's page lists, in the page's language; null for any other subject, and when there are more than the page counts
     * @param  array<string, Deferred>  $later  the values read only when a template asks: picture, siblings and topics
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly ?string $description = null,
        public readonly ?ImageRef $image = null,
        public readonly ?string $url = null,
        public readonly ?string $taxonomy = null,
        public readonly ?TermLink $parent = null,
        public readonly array $children = [],
        public readonly ?string $role = null,
        public readonly ?string $coverage = null,
        public readonly array $links = [],
        public readonly ?int $publishedCount = null,
        private readonly array $later = [],
    ) {}

    /**
     * An author's picture, as a byline's `picture` is: its address on this site and its alt text; null for any other subject, and for an author with none, when a theme draws their initials. Read the first time a template asks, never otherwise.
     *
     * @var array{url: string, alt: string}|null
     *
     * @since 5.0.0
     */
    public ?array $picture {
        get => ($this->later['picture'] ?? null)?->value();
    }

    /**
     * The terms under the same parent as this one, itself among them, that hold at least one published item, by name, at most 100: what a child category's page offers beside it. None for a top term and any other subject. Read from the database the first time a template asks, never otherwise.
     *
     * @var list<TermLink>
     *
     * @since 5.0.0
     */
    public array $siblings {
        get => ($this->later['siblings'] ?? null)?->value() ?? [];
    }

    /**
     * The tags its newest items use most, the most used first, at most 12: a hierarchical taxonomy's term's, from its newest 1,000 published items. None for any other subject. Read from the database the first time a template asks, never otherwise.
     *
     * @var list<TermLink>
     *
     * @since 5.0.0
     */
    public array $topics {
        get => ($this->later['topics'] ?? null)?->value() ?? [];
    }
}
