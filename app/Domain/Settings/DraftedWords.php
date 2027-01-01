<?php

/**
 * How a design draft holds a setting's words in another language (issue
 * 1940): beside the settings themselves, under the setting's key and the
 * language, `footer_note@fr`, which no setting's key can be. Empty takes that
 * language's words out.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Settings;

final class DraftedWords
{
    /**
     * The setting and the language a draft's key names, or null for a setting's own key.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function split(string $key): ?array
    {
        $parts = explode('@', $key, 2);

        return count($parts) === 2 ? [$parts[0], $parts[1]] : null;
    }

    /**
     * A draft's words, by language, then setting.
     *
     * @param  array<string, mixed>  $draft
     *
     * @return array<string, array<string, mixed>>
     */
    public static function in(array $draft): array
    {
        $words = [];

        foreach ($draft as $key => $value) {
            $named = self::split((string) $key);

            if ($named !== null) {
                $words[$named[1]][$named[0]] = $value;
            }
        }

        return $words;
    }
}
