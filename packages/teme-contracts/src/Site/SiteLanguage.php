<?php

/**
 * One of the site's languages, as SiteInfo::languages() lists it.
 *
 * @package Teme
 * @since   1.27.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Site;

/**
 * One of the site's languages, as SiteInfo::languages() lists it.
 *
 * @since 1.27.0
 */
final readonly class SiteLanguage
{
    /**
     * @param  string  $tag  its BCP 47 tag, such as `fr` or `pt-BR`: what NewItem and ItemQuery take
     * @param  string  $name  its name in English, "French"
     * @param  string  $nativeName  its own name, "Français"
     * @param  bool  $default  whether it is the site's default language
     * @param  bool  $shown  whether readers are shown it
     * @param  bool  $rightToLeft  whether it is written right to left
     *
     * @since 1.27.0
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
