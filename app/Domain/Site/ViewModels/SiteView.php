<?php

/**
 * The site as every theme view sees it, as `$site`: its name and tagline, its
 * home address, and its language, both as a locale for PHP, such as "pt_BR",
 * and as the BCP 47 tag `lang` takes, such as "pt-BR"; the current year on
 * the site's clock, for a footer's copyright; and its logo.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

use App\Domain\Regions\RegionDrawing;
use App\Domain\Site\PublishedCounts;
use App\Domain\Site\SiteAddresses;
use App\Domain\Site\SiteLogo;
use App\Domain\Site\SitePublisher;
use App\Domain\Site\SocialLinks;

/**
 * The site as every theme view sees it, as `$site`: its name and tagline,
 * its home address, and its language, both as a locale for PHP,
 * such as "pt_BR", and as the BCP 47 tag `lang` takes, such as "pt-BR";
 * and the current year on the site's clock, for a footer's copyright; the
 * posts page's address and each type's archive page's; and its logo.
 */
final class SiteView
{
    /**
     * @param  string  $name  the site's name
     * @param  string  $tagline  the site's tagline
     * @param  string  $url  the site's home address, the whole of it
     * @param  string  $locale  the site's default language as a locale for PHP, such as pt_BR
     * @param  string  $language  the site's default language as the BCP 47 tag `lang` takes, such as pt-BR
     * @param  int  $year  the current year on the site's clock
     */
    public function __construct(
        public readonly string $name,
        public readonly string $tagline,
        public readonly string $url,
        public readonly string $locale,
        public readonly string $language,
        public readonly int $year,
        private readonly ?SiteAddresses $addresses = null,
        private readonly ?SiteLogo $siteLogo = null,
        private readonly ?PublishedCounts $counts = null,
        private readonly ?SocialLinks $links = null,
        private readonly ?SitePublisher $whoPublishes = null,
        private readonly ?RegionDrawing $drawing = null,
    ) {}

    /**
     * One of the theme's regions card by card, in order, for a design that stands an editor's cards among its own parts: each with its `type`, `attrs` and `html`, safe to print unescaped. What plugins place in or around the region is among them, marked `inserted`. Use it in place of `<x-teme::region>`, never beside it, or its cards show twice. None for an empty region, one the theme doesn't declare, and one that waits for a width, which is loaded as one.
     *
     * @param  string  $name  the region's slug, as the theme's manifest declares it
     *
     * @return list<Block>
     *
     * @since 5.0.0
     */
    public function regionCards(string $name): array
    {
        return $this->drawing?->cards($name) ?? [];
    }

    /**
     * Whether a region has anything to draw: the same answer `@regionHasContent` gives, as a value to join with others.
     *
     * @param  string  $name  the region's slug, as the theme's manifest declares it
     *
     * @since 5.0.0
     */
    public function regionHasContent(string $name): bool
    {
        return $this->drawing?->hasContent($name) ?? false;
    }

    /**
     * Who publishes the site, as Settings › Search and social tells search engines, with a `name` and a `url`: an organization's name, or the site's while none is typed, and the home page; a person's name and their author page. Null while the setting names nobody. For a footer's copyright line, so the page and its structured data say the same. Read the first time a template asks, never otherwise.
     *
     * @since 5.0.0
     */
    public ?Publisher $publisher {
        get => $this->whoPublishes?->publisher();
    }

    /**
     * The organization that owns the publisher, with its `name` and the `url` of its own website; null when none is named there. Read as `publisher` is.
     *
     * @since 5.0.0
     */
    public ?Publisher $publisherOwner {
        get => $this->whoPublishes?->owner();
    }

    /**
     * The site's social links, in the order they were put in under Settings › General, each with its `url`, `name`, `network` and `icon()`. Read the first time a template asks, never otherwise.
     *
     * @var list<SocialLink>
     *
     * @since 3.1.0
     */
    public array $social {
        get => $this->links?->all() ?? [];
    }

    /**
     * How many published items the site has, in the page's language, of the types with an archive page; for a line such as "Search 14,000 stories". Read the first time a template asks, never otherwise.
     *
     * @since 3.1.0
     */
    public int $published {
        get => $this->counts?->site() ?? 0;
    }

    /**
     * The site's logo, chosen under Settings › Design, with the site's name as its alt text, for `<x-teme::image>` with the `logo` context; null when none is chosen or it is in the trash, when a theme draws the site's name instead. Read the first time a template asks, never otherwise.
     *
     * @since 1.17.0
     */
    public ?ImageRef $logo {
        get => $this->siteLogo?->image();
    }

    /**
     * The address of the page listing the latest posts, in the page's language: the posts page when Settings › Home page and lists names one, else the home page while it shows the latest posts; an empty string while a static front page is shown and no posts page is live, since no page lists them. Read the first time a template asks, never otherwise.
     */
    public string $postsUrl {
        get => $this->addresses?->posts() ?? '';
    }

    /**
     * The address of the site's main feed in the page's language, made now from the current site address; for a footer's feed link. Read the first time a template asks, never otherwise.
     *
     * @since 1.22.0
     */
    public string $feedUrl {
        get => $this->addresses?->feed() ?? '';
    }

    /**
     * The address of each public type's archive page, by type key, in the page's language; the first public type's, which lists the latest posts, is `$postsUrl` and has no key while that is empty. Read the first time a template asks, never otherwise.
     *
     * @var array<string, string>
     */
    public array $archives {
        get => $this->addresses?->archives() ?? [];
    }
}
