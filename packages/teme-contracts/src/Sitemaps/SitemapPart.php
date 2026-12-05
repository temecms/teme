<?php

/**
 * One part of core's sitemap index: the home page, a type's items, a
 * taxonomy's terms, the archive pages or the author pages.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Sitemaps;

/**
 * One part of core's sitemap index, as ChoosesSitemapParts is offered it:
 * its kind, the type or taxonomy it lists, and its label in the admin's
 * language. Its kind is a string, not an enum, so kinds can be added later;
 * a plugin should treat a kind it doesn't know by its name and label alone.
 *
 * @since 1.16.0
 */
final readonly class SitemapPart
{
    /** The site's home page. @since 1.16.0 */
    public const string HOME = 'home';

    /** A content type's items; the key is the type's. @since 1.16.0 */
    public const string ITEMS = 'items';

    /** A taxonomy's terms; the key is the taxonomy's. @since 1.16.0 */
    public const string TERMS = 'terms';

    /** The archive pages. @since 1.16.0 */
    public const string ARCHIVES = 'archives';

    /** The author pages. @since 1.16.0 */
    public const string AUTHORS = 'authors';

    /**
     * @param  string  $kind  one of the constants above, or a kind added later
     * @param  string|null  $key  the type's or taxonomy's key, or null for a part of its own
     * @param  string  $label  the part's name in the admin's language, such as "Posts"
     *
     * @since 1.16.0
     */
    public function __construct(
        public string $kind,
        public ?string $key,
        public string $label,
    ) {}

    /**
     * The child's name in the sitemap index, such as `home`, `items-post`
     * or `terms-tag`: the name SitemapChoice::leaveOut() takes.
     *
     * @since 1.16.0
     */
    public function name(): string
    {
        return $this->key === null ? $this->kind : $this->kind.'-'.$this->key;
    }
}
