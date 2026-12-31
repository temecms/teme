<?php

/**
 * Which settings are words a site writes once per language (I-3360): the
 * site title and tagline, Search and social's title templates and what the
 * home page says of itself, the menu each theme slot shows, and a theme's own
 * words. Every other setting has one value for every
 * language. Their other languages' values are kept in the group row's
 * `translations`, and read over the default's on a page in that language.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Domain\Design\ThemeWords;
use App\Domain\Menus\ThemeSlotSettings;
use App\Domain\Seo\HomePageWords;
use App\Domain\Seo\SearchAndSocial;

final class TranslatableSettings
{
    /** The general group's words. */
    private const array GENERAL = ['site_title', 'tagline'];

    /**
     * Whether this group's setting has words per language.
     */
    public static function has(string $group, string $key): bool
    {
        return match (true) {
            $group === 'general' => in_array($key, self::GENERAL, true),
            // Every title template, never the separator between their parts; and all the home page says of itself (issue 2014).
            $group === SearchAndSocial::KEY => (str_starts_with($key, 'title_') && $key !== 'title_separator') || in_array($key, HomePageWords::KEYS, true),
            // A theme's slots, `nav_{slot}`, and its own words: its text, long text and addresses (issue 1940).
            str_starts_with($group, ThemeSlotSettings::GROUP_PREFIX) => str_starts_with($key, ThemeSlotSettings::SETTING_PREFIX) || in_array($key, app(ThemeWords::class)->keys($group), true),
            default => false,
        };
    }

    /**
     * The keys of a group's settings that have words per language, in the
     * group's order.
     *
     * @param  list<string>  $keys  every key the group declares
     *
     * @return list<string>
     */
    public static function among(string $group, array $keys): array
    {
        return array_values(array_filter($keys, fn (string $key): bool => self::has($group, $key)));
    }
}
