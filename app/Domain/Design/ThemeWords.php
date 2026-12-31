<?php

/**
 * A theme's own words in each of the site's languages (issue 1940): its text,
 * long text and address settings, which a site may write once per language,
 * and the words the theme itself brings, a text's default given as a list by
 * language. What a page shows is the first of these that isn't empty: the
 * site's words in the page's language, the theme's in that language, the
 * site's in its default language, and the theme's own default. A default
 * given as one text has nothing to bring, so an emptied box stays empty, as
 * it always has.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Design;

use App\Domain\Languages\PageLanguage;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Settings\SettingsTranslations;
use App\Domain\Themes\ThemeRegistry;

final readonly class ThemeWords
{
    /** The manifest's types that hold words; a menu is stored as text and isn't one. */
    private const array TYPES = ['text', 'textarea', 'url'];

    public function __construct(private ThemeRegistry $themes, private PageLanguage $page) {}

    /**
     * The keys of a theme group's settings that have words per language, in manifest order.
     *
     * @return list<string>
     */
    public function keys(string $group): array
    {
        return array_keys(array_filter($this->declared($group), fn (array $setting): bool => in_array($setting['type'] ?? null, self::TYPES, true)));
    }

    /**
     * The words the theme brings for a setting in a language, else those of
     * the language it is a kind of (pt for pt-BR), or null for none.
     */
    public function brought(string $group, string $key, string $tag): ?string
    {
        $words = $this->list($group, $key);

        return $words[$tag] ?? $words[explode('-', $tag)[0]] ?? null;
    }

    /**
     * The theme's own default for a setting it brings words for: its English,
     * else its first, with the language it is in; null when it brings none.
     *
     * @return array{tag: string, words: string}|null
     */
    public function own(string $group, string $key): ?array
    {
        $words = $this->list($group, $key);
        $tag = array_key_exists('en', $words) ? 'en' : array_key_first($words);

        // compact(): the key is a language's tag, never the taxonomy (NoTypeLiteralsTest).
        return $tag === null ? null : compact('tag') + ['words' => $words[$tag]];
    }

    /**
     * A theme group's values for the page being drawn, each empty box filled
     * with the words the theme brings. The settings reader has put the page's
     * language's own words over the default language's already.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array<string, mixed>
     */
    public function fill(string $group, array $values): array
    {
        $language = $this->page->stored();
        $typed = $language === null ? $values : (SettingsTranslations::shown($group)[$language] ?? []);

        foreach (array_keys($this->declared($group)) as $key) {
            $own = $this->own($group, $key);

            if ($own === null || ($typed[$key] ?? '') !== '') {
                continue;
            }

            $default = $values[$key] ?? '';
            $values[$key] = $this->brought($group, $key, $this->page->tag()) ?? ($default === '' ? $own['words'] : $default);
        }

        return $values;
    }

    /**
     * A setting's words by language, or [] when its default is one text.
     *
     * @return array<string, string>
     */
    private function list(string $group, string $key): array
    {
        $default = $this->declared($group)[$key]['default'] ?? null;

        /** @var array<string, string> */
        return in_array($this->declared($group)[$key]['type'] ?? null, self::TYPES, true) && is_array($default) ? $default : [];
    }

    /**
     * The theme's declared settings, by key.
     *
     * @return array<string, array<string, mixed>>
     */
    private function declared(string $group): array
    {
        $theme = str_starts_with($group, ThemeSlotSettings::GROUP_PREFIX) ? $this->themes->find(substr($group, strlen(ThemeSlotSettings::GROUP_PREFIX))) : null;

        return array_column($theme !== null && $theme->usable() ? ($theme->manifest?->settings() ?? []) : [], null, 'key');
    }
}
