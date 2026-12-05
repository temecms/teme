<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Mapmaker;

use Closure;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Sitemaps\ChoosesSitemapParts;
use Teme\Contracts\Sitemaps\SitemapChoice;
use Teme\Contracts\Sitemaps\SitemapParts;

/**
 * A fixture plugin that chooses the sitemap's parts. The tests set what it
 * answers and read what it was offered.
 */
final class Mapmaker implements ChoosesSitemapParts, Plugin
{
    /** @var (Closure(SitemapParts): mixed)|null */
    public static ?Closure $choice = null;

    /** @var list<SitemapParts> */
    public static array $offered = [];

    public static function reset(): void
    {
        self::$choice = null;
        self::$offered = [];
    }

    public function register(Hooks $hooks): void {}

    public function sitemapParts(SitemapParts $offered): SitemapChoice
    {
        self::$offered[] = $offered;

        /** @var SitemapChoice */
        return self::$choice === null ? SitemapChoice::all() : (self::$choice)($offered);
    }
}
