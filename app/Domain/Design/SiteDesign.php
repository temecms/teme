<?php

/**
 * What core draws from the design settings: the site's brand colour, the three
 * theme settings core reads by fixed name when the active theme declares
 * them — `color_scheme`, `featured_image_style` and `use_brand_colour`
 * (docs/architecture/themes.md) — and all the active theme's own settings for
 * its views: the one reader of a theme's settings. Scoped per request;
 * themeSettings() is built once.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design;

use App\Domain\Addresses\Addresses;
use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Languages\PageLanguage;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaUrls;
use App\Domain\Menus\Models\Navigation;
use App\Domain\Menus\SlotMenus;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Site\PublishedCounts;
use App\Domain\Site\ViewModels\TermLink;
use App\Domain\Themes\ActiveTheme;
use App\Domain\Themes\ManifestValidator;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\SettingsReader;

final class SiteDesign
{
    /** The schemes `color_scheme` may name; auto follows the reader's own. */
    public const array SCHEMES = ['auto', 'light', 'dark'];

    /** @var array<string, mixed>|null */
    private ?array $themeSettings = null;

    public function __construct(
        private ActiveTheme $active,
        private SettingsReader $settings,
        private SettingsRegistry $registry,
    ) {}

    /**
     * Empties the memo for a page about to be drawn: a theme's menu settings mark that page's own items.
     */
    public function start(): void
    {
        $this->themeSettings = null;
    }

    /**
     * The site's brand colour, `#rrggbb`, or '' when unset (issue 261).
     */
    public function brand(): string
    {
        return $this->settings->string('design', 'brand');
    }

    /**
     * Whether the active theme uses the site's brand as its accent
     * (`use_brand_colour`), so Document writes accent from brand.
     *
     * @since 1.8.0
     */
    public function usesBrandAsAccent(): bool
    {
        return $this->themeSetting('use_brand_colour') === true;
    }

    /**
     * The active theme's chosen style variation (issue 371), or null when
     * the theme declares none or the value is not one of them. A design
     * preview's draft is read through SettingsReader.
     *
     * @since 1.8.0
     */
    public function style(): ?string
    {
        $styles = $this->active->get()?->manifest?->styles() ?? [];

        if ($styles === []) {
            return null;
        }

        $chosen = $this->themeSetting(ManifestValidator::STYLE_SETTING);

        return is_string($chosen) && array_key_exists($chosen, $styles) ? $chosen : array_key_first($styles);
    }

    /**
     * The colour scheme the page is drawn in: the active theme's
     * `color_scheme` when it declares one with a known value, else auto.
     */
    public function scheme(): string
    {
        $scheme = $this->themeSetting('color_scheme');

        return in_array($scheme, self::SCHEMES, true) ? $scheme : 'auto';
    }

    /**
     * Whether an article leads with its featured image: false only when the
     * active theme's `featured_image_style` is hidden.
     */
    public function showsFeaturedImage(): bool
    {
        return $this->themeSetting('featured_image_style') !== 'hidden';
    }

    /**
     * The active theme's own settings, key => value, as its `theme.{code}`
     * group holds them (a design preview's drafts over the live values),
     * without its menu places; [] with no usable theme or no such group.
     * Every theme view gets them as `$themeSettings` (ThemeSettingsComposer).
     * Built once per page. Its words are those of the page's language, an
     * empty box filled as ThemeWords says. An image is `{url, alt}`; a menu
     * is its items as navigation slots give them; every other type keeps its
     * stored value.
     *
     * @return array<string, mixed>
     */
    public function themeSettings(): array
    {
        if ($this->themeSettings !== null) {
            return $this->themeSettings;
        }

        $group = $this->group();

        if ($group === null) {
            return $this->themeSettings = [];
        }

        $values = array_filter(
            $this->settings->group($group),
            fn (string $key): bool => ! str_starts_with($key, ThemeSlotSettings::SETTING_PREFIX),
            ARRAY_FILTER_USE_KEY,
        );

        $values = app(ThemeWords::class)->fill($group, $values);
        $types = $this->declaredTypes();

        foreach ($values as $key => $value) {
            $values[$key] = match ($types[$key] ?? null) {
                'image' => $this->imageOf(is_string($value) ? $value : ''),
                'menu' => $this->menuOf(is_string($value) ? $value : ''),
                default => $value,
            };
        }

        // One read for every term chosen in a term or terms setting, never one each.
        $values = $this->withTerms($values, $types);

        return $this->themeSettings = $values;
    }

    /**
     * The term and terms settings as TermLinks, a term's as one or null and a list's in the order chosen; a slug with no term now, or whose taxonomy this theme doesn't declare, is left out.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $types
     *
     * @return array<string, mixed>
     */
    private function withTerms(array $values, array $types): array
    {
        $theme = $this->active->get()?->manifest?->settings() ?? [];
        $asked = [];

        foreach ($theme as $setting) {
            $key = $setting['key'] ?? null;

            if (is_string($key) && in_array($setting['type'] ?? null, ['term', 'terms'], true) && is_string($setting['taxonomy'] ?? null)) {
                $asked[$key] = $setting['taxonomy'];
            }
        }

        if ($asked === []) {
            return $values;
        }

        $slugs = [];

        foreach ($asked as $key => $taxonomy) {
            foreach ((array) ($values[$key] ?? []) as $slug) {
                if (is_string($slug) && $slug !== '') {
                    $slugs[$taxonomy][$slug] = $slug;
                }
            }
        }

        $found = [];
        $language = app(PageLanguage::class)->stored();

        foreach ($slugs as $taxonomy => $some) {
            foreach (DB::table('terms')->leftJoin('paths', fn ($join) => $join->on('paths.target_id', '=', DB::raw('terms.id::text'))->where('paths.target_type', 'term')->where('paths.is_current', true))
                ->where('terms.taxonomy', $taxonomy)->whereIn('terms.slug', array_values($some))
                // Two languages may share a slug (issue 1516): the last one read stays, the page's own, else the default language's.
                ->orderByRaw('CASE WHEN terms.language IS NOT DISTINCT FROM ? THEN 2 WHEN terms.language IS NULL THEN 1 ELSE 0 END', [$language])
                ->get(['terms.id', 'terms.name', 'terms.slug', 'paths.path']) as $term) {
                app(RenderRecord::class)->tag(PageTags::term((string) $term->id));
                $found[$taxonomy][(string) $term->slug] = PublishedCounts::link((string) $term->id, (string) $term->name, $term->path === null ? '' : Addresses::toUrl((string) $term->path), $taxonomy);
            }
        }

        foreach ($asked as $key => $taxonomy) {
            $links = array_values(array_filter(array_map(fn (mixed $slug): ?TermLink => is_string($slug) ? ($found[$taxonomy][$slug] ?? null) : null, (array) ($values[$key] ?? []))));
            $values[$key] = ($types[$key] ?? null) === 'terms' ? $links : ($links[0] ?? null);
        }

        return $values;
    }

    /**
     * One of the active theme's own settings, or null when there is no
     * active theme or it doesn't declare that setting.
     */
    private function themeSetting(string $key): mixed
    {
        $group = $this->group();

        if ($group === null || $this->registry->find($group)?->setting($key) === null) {
            return null;
        }

        return $this->settings->get($group, $key);
    }

    /**
     * The active theme's settings group, or null with no usable theme or
     * no group registered for it.
     */
    private function group(): ?string
    {
        $theme = $this->active->get();
        $group = $theme === null ? null : ThemeSlotSettings::groupKey($theme->code);

        return $group !== null && $this->registry->find($group) !== null ? $group : null;
    }

    /**
     * Each of the active theme's declared setting keys to its manifest type.
     *
     * @return array<string, string>
     */
    private function declaredTypes(): array
    {
        $types = [];

        foreach ($this->active->get()?->manifest?->settings() ?? [] as $setting) {
            if (is_string($setting['key'] ?? null) && is_string($setting['type'] ?? null)) {
                $types[$setting['key']] = $setting['type'];
            }
        }

        return $types;
    }

    /**
     * An image setting for a template: its public address and alt text, or
     * null when none is chosen or the image is gone.
     *
     * @return array{url: string, alt: string}|null
     */
    private function imageOf(string $id): ?array
    {
        if ($id === '') {
            return null;
        }

        $row = DB::table('media')->where('id', $id)->where('kind', 'image')->whereNull('deleted_at')->first(['id', 'kind', 'variants', 'alt', 'file_version', 'name', 'extension', 'width', 'height']);

        if ($row === null) {
            return null;
        }

        app(RenderRecord::class)->tag(PageTags::media($id));

        $variants = MediaCopies::forRow($row);
        $url = MediaUrls::largest($variants, $id) ?? MediaUrls::variant($variants, 'thumb', $id);

        return $url === null ? null : ['url' => $url, 'alt' => (string) ($row->alt ?? '')];
    }

    /**
     * A menu setting for a template: its tree as navigation slots give it,
     * or null when none is chosen or the menu is gone.
     *
     * @return list<array<string, mixed>>|null
     */
    private function menuOf(string $id): ?array
    {
        if ($id === '') {
            return null;
        }

        $menu = Navigation::query()->find($id);

        return $menu === null ? null : app(SlotMenus::class)->drawn($menu);
    }
}
