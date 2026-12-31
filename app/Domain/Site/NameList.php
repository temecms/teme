<?php

/**
 * Joins names as a language writes a list: "Ada, Mara and Tunde" in
 * English, "Ada、Mara、Tunde" in Japanese (issue 1968). The patterns are
 * those of the Unicode locale data PHP carries, which holds only what a
 * language does differently from the one it comes from.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use Locale;
use ResourceBundle;

final class NameList
{
    /** A list in the root of the locale data, for a part no locale names. */
    private const array PLAIN = ['2' => '{0}, {1}', 'start' => '{0}, {1}', 'middle' => '{0}, {1}', 'end' => '{0}, {1}'];

    /**
     * Returns the parts joined, each used as it is given, so markup stays markup.
     *
     * @param  list<string>  $parts
     */
    public static function join(array $parts, string $locale): string
    {
        $count = count($parts);

        if ($count < 2) {
            return $parts[0] ?? '';
        }

        if ($count === 2) {
            return self::fill(self::pattern($locale, '2'), $parts[0], $parts[1]);
        }

        // From the end, as the data means its patterns to be used: the last two, then each before them, and the first.
        $list = self::fill(self::pattern($locale, 'end'), $parts[$count - 2], $parts[$count - 1]);

        for ($index = $count - 3; $index > 0; $index--) {
            $list = self::fill(self::pattern($locale, 'middle'), $parts[$index], $list);
        }

        return self::fill(self::pattern($locale, 'start'), $parts[0], $list);
    }

    private static function fill(string $pattern, string $first, string $second): string
    {
        return strtr($pattern, ['{0}' => $first, '{1}' => $second]);
    }

    /** One part of the locale's list, from the nearest locale that names it. */
    private static function pattern(string $locale, string $part): string
    {
        $locale = Locale::canonicalize($locale) ?? $locale;
        $language = Locale::getPrimaryLanguage($locale) ?? $locale;

        // A language the data doesn't have would be answered with the server's own.
        if (ResourceBundle::create($language, null, false) === null) {
            return self::PLAIN[$part];
        }

        // English of no country is written as Teme's own words are: no comma before "and".
        foreach ([$locale === 'en' ? 'en_GB' : $locale, $language] as $one) {
            // Asked with its parents: British English's list is that of English outside America.
            $patterns = ResourceBundle::create($one, null, true)?->get('listPattern')?->get('standard');
            $pattern = $patterns instanceof ResourceBundle ? $patterns->get($part) : null;

            if (is_string($pattern) && $pattern !== '') {
                return $pattern;
            }
        }

        return self::PLAIN[$part];
    }
}
