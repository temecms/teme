<?php

/**
 * A plugin's answer to ChoosesSitemapParts: list everything, leave some
 * parts out, or switch the sitemap off.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Sitemaps;

/**
 * A plugin's answer to ChoosesSitemapParts: list everything offered, leave
 * out some parts by name, or switch the sitemap off. Core joins every
 * plugin's answers: a part any plugin leaves out is left out, and the
 * sitemap is off when any plugin says so.
 *
 * @since next
 */
final readonly class SitemapChoice
{
    /**
     * @param  list<string>  $leaveOut  the names of the parts to leave out, as SitemapPart::name() gives them
     *
     * @since next
     */
    public function __construct(
        public bool $off = false,
        public array $leaveOut = [],
    ) {}

    /**
     * List every part offered.
     *
     * @since next
     */
    public static function all(): self
    {
        return new self;
    }

    /**
     * Leave out the parts with these names.
     *
     * @since next
     */
    public static function leaveOut(string ...$names): self
    {
        return new self(false, array_values($names));
    }

    /**
     * Switch the sitemap off: /sitemap.xml and every part answer 404, and
     * robots.txt has no Sitemap line.
     *
     * @since next
     */
    public static function off(): self
    {
        return new self(true);
    }
}
