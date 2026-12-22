<?php

/**
 * An item's target keyword, and where a text uses it: letter case, accents,
 * punctuation and a hyphen or its absence make no difference, so "wifi"
 * finds "Wi-Fi", and only whole words count.
 *
 * @package teme/seo
 * @since   1.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Keywords;

use Normalizer;

final readonly class Keyword
{
    /** The key of the field that holds it, among Teme SEO's own values on an item. */
    public const string FIELD = 'keyword';

    /** The longest keyword, in characters. */
    public const int LONGEST = 100;

    /** Content types whose items have a target keyword. */
    public const array TYPES = ['post', 'page'];

    /** Scripts written without spaces between words, where a match needs no word's edge. */
    private const string UNSPACED = '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u';

    /**
     * @param  string  $words  as the person typed it, trimmed
     */
    private function __construct(public string $words) {}

    /**
     * Returns the keyword among an item's own values, or null when it has
     * none, or none that holds a letter or a digit.
     *
     * @param  array<string, mixed>  $own
     */
    public static function of(array $own): ?self
    {
        return self::from($own[self::FIELD] ?? null);
    }

    /**
     * Returns the keyword these words are, or null when they hold no letter or digit.
     */
    public static function from(mixed $words): ?self
    {
        $words = is_string($words) ? trim((string) preg_replace('/\s+/u', ' ', $words)) : '';

        return self::fold($words, true) === '' ? null : new self($words);
    }

    /**
     * Returns the form two keywords share when they target the same words.
     */
    public function key(): string
    {
        return self::fold($this->words, true);
    }

    /**
     * Returns whether the text uses the keyword.
     */
    public function in(string $text): bool
    {
        return $this->count($text) > 0;
    }

    /**
     * Returns how many times the text uses the keyword.
     */
    public function count(string $text): int
    {
        $most = 0;

        foreach (array_unique([self::fold($text, true), self::fold($text, false)]) as $folded) {
            foreach (array_unique([self::fold($this->words, true), self::fold($this->words, false)]) as $wanted) {
                // Each word stands between spaces of its own, so two uses side by side are both counted.
                $most = max($most, preg_match(self::UNSPACED, $wanted) === 1
                    ? substr_count(str_replace(' ', '', $folded), str_replace(' ', '', $wanted))
                    : substr_count(self::spaced($folded), self::spaced($wanted)));
            }
        }

        return $most;
    }

    /**
     * Returns whether an address's last part uses every word of the keyword,
     * in any order, or null when it can't be told: an address is written in
     * Latin letters, so a keyword in another script is never found in one.
     */
    public function inSlug(string $slug): ?bool
    {
        if ($slug === '' || preg_match('/^[\p{Latin}\p{N} ]+$/u', self::fold($this->words, false)) !== 1) {
            return null;
        }

        $parts = explode(' ', self::fold($slug, false));

        return $this->in($slug) || array_diff(explode(' ', self::fold($this->words, false)), $parts) === [];
    }

    /**
     * Lower case, no accents on Latin letters, and one space between words.
     */
    private static function fold(string $text, bool $joinHyphens): string
    {
        $text = mb_strtolower($text);
        $apart = Normalizer::normalize($text, Normalizer::FORM_D);

        if (is_string($apart)) {
            $text = (string) preg_replace('/(?<=\p{Latin})\p{Mn}+/u', '', $apart);
        }

        // An apostrophe never parts a word; a hyphen between letters may or may not.
        $text = (string) preg_replace($joinHyphens ? '/(?<=[\p{L}\p{N}])[\'’\-‐‑](?=[\p{L}\p{N}])/u' : '/(?<=[\p{L}\p{N}])[\'’](?=[\p{L}\p{N}])/u', '', $text);

        return trim((string) preg_replace('/[^\p{L}\p{N}\p{M}]+/u', ' ', $text));
    }

    private static function spaced(string $folded): string
    {
        return ' '.str_replace(' ', '  ', $folded).' ';
    }
}
