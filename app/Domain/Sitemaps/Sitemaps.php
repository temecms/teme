<?php

/**
 * The sitemaps (I-296): the index of every page of every child the
 * registered providers give, and the page an address names. A page's
 * address carries its first key, which the index read off in one pass, so
 * no page is found by OFFSET; the keys each child's index gave are kept,
 * and a page answers only for one of them, so there are as many addresses
 * as pages.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Sitemaps;

use App\Domain\Cache\PageCache;
use App\Domain\Cache\RenderRecord;
use App\Domain\Plugins\Seo\PluginSitemapChoices;
use App\Domain\Plugins\Seo\PluginSitemaps;
use App\Domain\Seo\WholeSite;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Types\TaxonomyRegistry;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Teme\Contracts\Sitemaps\SitemapPart;
use Teme\Contracts\Sitemaps\SitemapParts;

final class Sitemaps
{
    /** Every sitemap's page-cache tag, a thing's: purging it removes them all. */
    public const string CACHE_TAG = 'sitemap';

    /** At most this many entries in the index, the protocol's limit. */
    public const int MOST_CHILDREN = 50000;

    /** Without the page cache, how long the index reuses a child's keys, in seconds. */
    public const int REUSE = 600;

    /** The application cache's key for a child's keys, before the child's name. */
    public const string KEPT = 'teme:sitemaps:starts:';

    /** A child's name; an underscore comes from a type's or taxonomy's key (issue 1827). */
    public const string NAME = '/^[a-z0-9][a-z0-9_]*(?:-[a-z0-9_]+)*$/';

    /** A page's first key, as its address carries it. */
    public const string KEY = '/^[0-9a-z]{1,26}$/';

    public function __construct(
        private readonly Container $container,
        private readonly RenderRecord $record,
    ) {}

    /**
     * Whether the sitemaps answer: never while the site discourages search
     * engines (I-291), nor while a plugin has switched them off.
     */
    public static function on(): bool
    {
        return ! WholeSite::discouraged() && ! app(self::class)->switchedOff();
    }

    /**
     * Whether a plugin that chooses sitemap parts has switched the sitemaps off.
     */
    public function switchedOff(): bool
    {
        return self::choices()->off(fn (): SitemapParts => $this->offered($this->everyChild()));
    }

    /**
     * The parts of core's index a plugin may leave out: core's own children
     * as they stand now, after its "hidden from search" rules, in the index's
     * order. Plugins' own sitemaps aren't offered.
     */
    public function parts(): SitemapParts
    {
        return $this->offered($this->everyChild());
    }

    /**
     * The parts of core's index that Search and social hides from search
     * engines now, as the parts' own providers read its hide boxes, in the
     * providers' order.
     */
    public function hiddenFromSearch(): SitemapParts
    {
        $parts = [];

        foreach ($this->container->tagged(SitemapProvider::TAG) as $provider) {
            if (! $provider instanceof HidesFromSearch) {
                continue;
            }

            foreach ($provider->hiddenFromSearch() as $name) {
                $part = self::part($name);

                if ($part !== null) {
                    $parts[] = $part;
                }
            }
        }

        return new SitemapParts($parts);
    }

    /**
     * A page's address, absolute, made now from the site's address: the
     * child's first page, or the page that starts at $from.
     */
    public static function address(string $name, ?string $from = null): string
    {
        return rtrim(url('/'), '/').'/sitemap-'.$name.($from === null ? '' : '.'.$from).'.xml';
    }

    /**
     * Every page of every child, absolute, in the providers' order: each
     * child's first page, then one a key, found afresh, or without the page
     * cache those found in the last REUSE seconds.
     *
     * @return list<string>
     */
    public function index(): array
    {
        $this->record->tag(self::CACHE_TAG);
        $addresses = [];

        foreach ($this->children() as $name => $provider) {
            $this->record->tag(...$provider->tags($name));
            $addresses[] = self::address($name);

            foreach ($this->starts($provider, $name, PageCache::enabled()) as $from) {
                $addresses[] = self::address($name, $from);
            }
        }

        // A child that has no entries yet isn't in the index, but its first entry must refresh it.
        foreach ($this->container->tagged(SitemapProvider::TAG) as $provider) {
            if ($provider instanceof SitemapProvider && $provider instanceof MayAppear) {
                foreach ($provider->mayAppear() as $name) {
                    $this->record->tag(...$provider->tags($name));
                }
            }
        }

        return array_slice($addresses, 0, self::MOST_CHILDREN);
    }

    /**
     * The page a file names, `{name}` or `{name}.{first key}`, or null: no
     * such child, a key of the wrong shape, or a key its index didn't give.
     */
    public function page(string $file): ?SitemapPage
    {
        [$name, $from] = array_pad(explode('.', $file, 2), 2, null);
        $provider = $this->children()[$name] ?? null;

        if ($provider === null || ($from !== null && preg_match(self::KEY, $from) !== 1)) {
            return null;
        }

        $this->record->tag(self::CACHE_TAG, ...$provider->tags($name));

        // A key nobody gave is no page, so a made-up address never becomes one more stored copy.
        if ($from !== null && ! in_array($from, $this->starts($provider, $name, false), true)) {
            return null;
        }

        $page = $provider->page($name, $from);
        $this->record->tag(...$page->tags);

        return $page;
    }

    /**
     * Each child's provider, by the child's name, in the providers' order,
     * but for core's children that a plugin leaves out.
     *
     * @return array<string, SitemapProvider>
     */
    private function children(): array
    {
        $children = $this->everyChild();

        foreach (self::choices()->leftOut(fn (): SitemapParts => $this->offered($children)) as $name) {
            unset($children[$name]);
        }

        return $children;
    }

    /**
     * This request's plugin choices, found when asked: a controller holding
     * this class outlives the request, and the choices must not.
     */
    private static function choices(): PluginSitemapChoices
    {
        return app(PluginSitemapChoices::class);
    }

    /**
     * Core's children as parts a plugin may leave out, each labelled in the
     * admin's language.
     *
     * @param  array<string, SitemapProvider>  $children
     */
    private function offered(array $children): SitemapParts
    {
        $parts = [];

        foreach ($children as $name => $provider) {
            $part = $provider instanceof PluginSitemaps ? null : self::part($name);

            if ($part !== null) {
                $parts[] = $part;
            }
        }

        return new SitemapParts($parts);
    }

    /**
     * The part of core's index with this name, labelled in the admin's
     * language, or null for a name that isn't one of core's.
     */
    public static function part(string $name): ?SitemapPart
    {
        $types = app(ContentTypeRegistry::class);
        $taxonomies = app(TaxonomyRegistry::class);
        $type = str_starts_with($name, ItemsSitemap::PREFIX) ? substr($name, strlen(ItemsSitemap::PREFIX)) : null;
        $taxonomy = str_starts_with($name, TermsSitemap::PREFIX) ? substr($name, strlen(TermsSitemap::PREFIX)) : null;

        return match (true) {
            $name === HomeSitemap::NAME => new SitemapPart(SitemapPart::HOME, null, __('Home page')),
            $name === ArchivesSitemap::NAME => new SitemapPart(SitemapPart::ARCHIVES, null, __('Archive pages')),
            $name === AuthorsSitemap::NAME => new SitemapPart(SitemapPart::AUTHORS, null, __('Author pages')),
            $type !== null && $types->has($type) => new SitemapPart(SitemapPart::ITEMS, $type, __($types->get($type)->plural)),
            $taxonomy !== null && $taxonomies->has($taxonomy) => new SitemapPart(SitemapPart::TERMS, $taxonomy, __($taxonomies->get($taxonomy)->plural)),
            default => null,
        };
    }

    /**
     * Every child's provider, by the child's name, in the providers' order.
     *
     * @return array<string, SitemapProvider>
     */
    private function everyChild(): array
    {
        $children = [];

        foreach ($this->container->tagged(SitemapProvider::TAG) as $provider) {
            if (! $provider instanceof SitemapProvider) {
                throw new LogicException('Registered as a sitemap provider, but '.get_debug_type($provider)." isn't one.");
            }

            foreach ($provider->names() as $name) {
                if (preg_match(self::NAME, $name) !== 1) {
                    throw new LogicException("A sitemap's name [{$name}] isn't one: lower-case letters, digits and underscores joined by hyphens.");
                }

                if (isset($children[$name])) {
                    throw new LogicException("Two sitemaps have the name [{$name}].");
                }

                $children[$name] = $provider;
            }
        }

        return $children;
    }

    /**
     * A child's keys: found afresh when $fresh; else those kept, of any age
     * with the page cache and at most REUSE seconds old without it, or
     * found and kept when there are none.
     *
     * @return list<string>
     */
    private function starts(SitemapProvider $provider, string $name, bool $fresh): array
    {
        $kept = Cache::get(self::KEPT.$name);
        $now = now()->getTimestamp();

        if (! $fresh && is_array($kept) && is_int($kept['at'] ?? null) && is_array($kept['starts'] ?? null)
            && (PageCache::enabled() || $kept['at'] > $now - self::REUSE)) {
            return array_values(array_filter($kept['starts'], is_string(...)));
        }

        $starts = $provider->starts($name);
        Cache::put(self::KEPT.$name, ['at' => $now, 'starts' => $starts], now()->addDay());

        return $starts;
    }
}
