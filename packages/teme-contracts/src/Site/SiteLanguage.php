<?php

/**
 * One of the site's languages, as SiteInfo lists them.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Site;

/**
 * One of the site's languages, as SiteInfo lists them.
 *
 * @since next
 */
final readonly class SiteLanguage
{
    /**
     * @param  string  $tag  its BCP 47 tag, such as pt-BR, as NewItem and ItemQuery take it
     * @param  string  $name  its name in English, such as Portuguese (Brazil)
     * @param  string  $nativeName  its name in itself, such as Português (Brasil)
     * @param  bool  $default  whether it is the site's default language
     * @param  bool  $shown  whether readers are shown it; the default always is
     * @param  bool  $rightToLeft  whether it is written from right to left
     *
     * @since next
     */
    public function __construct(
        public string $tag,
        public string $name,
        public string $nativeName,
        public bool $default,
        public bool $shown,
        public bool $rightToLeft,
    ) {}
}
