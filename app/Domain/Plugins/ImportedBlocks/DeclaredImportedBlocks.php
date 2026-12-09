<?php

/**
 * The blocks and shortcodes of an old WordPress site that a plugin declares
 * it can take over, `contributes.importedBlocks`: their shape as the
 * manifest gives them, what is wrong with them, and the line a person
 * agrees to.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks;

use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\PluginWords;

final class DeclaredImportedBlocks
{
    /** At most this many blocks and shortcodes a plugin takes over. */
    public const int MOST = 40;

    /** What an imported block was on the old site. */
    public const array KINDS = ['block', 'shortcode'];

    /** A block's name on the old site: a namespace and a name, as WordPress registers them. */
    public const string BLOCK_NAME = '/^[a-z0-9][a-z0-9-]{0,63}\/[a-z0-9][a-z0-9-]{0,63}$/D';

    /** A shortcode's name on the old site, as WordPress allows one. */
    public const string SHORTCODE_NAME = '/^[A-Za-z0-9_][A-Za-z0-9_-]{0,99}$/D';

    /** The places a card of a plugin may be put, and the one that lets it into an article. */
    public const string ARTICLES = 'articles';

    /**
     * The well-formed declarations, in declared order, each its kind, name
     * and the id of the card it becomes.
     *
     * @return list<array{kind: string, name: string, card: string}>
     */
    public static function of(Manifest $manifest): array
    {
        $entries = $manifest->contributes()['importedBlocks'] ?? null;
        $declared = [];

        foreach (is_array($entries) && array_is_list($entries) ? $entries : [] as $entry) {
            if (is_array($entry) && is_string($entry['kind'] ?? null) && is_string($entry['name'] ?? null) && is_string($entry['card'] ?? null)) {
                $declared[] = ['kind' => $entry['kind'], 'name' => $entry['name'], 'card' => $entry['card']];
            }
        }

        return $declared;
    }

    /**
     * What is wrong with a plugin's declared imported blocks, in words for
     * its author.
     *
     * @param  array<string, mixed>  $contributes  the plugin's whole contributes, for the cards it names
     *
     * @return list<string>
     */
    public static function errors(mixed $declared, array $contributes): array
    {
        if (! is_array($declared) || ! array_is_list($declared) || $declared === []) {
            return [__('importedBlocks must list the blocks and shortcodes the plugin takes over.')];
        }

        $errors = count($declared) > self::MOST ? [__('A plugin can take over at most 40 blocks and shortcodes.')] : [];
        $cards = self::cards($contributes);
        $seen = [];

        foreach ($declared as $entry) {
            $entry = is_array($entry) ? $entry : [];
            $kind = is_string($entry['kind'] ?? null) ? $entry['kind'] : '';
            $name = is_string($entry['name'] ?? null) ? $entry['name'] : '';
            $card = is_string($entry['card'] ?? null) ? $entry['card'] : '';

            foreach (array_keys($entry) as $key) {
                if (! in_array($key, ['kind', 'name', 'card'], true)) {
                    $errors[] = __('An imported block can’t have :key.', ['key' => (string) $key]);
                }
            }

            if (! in_array($kind, self::KINDS, true)) {
                $errors[] = __('An imported block’s kind is block or shortcode.');

                continue;
            }

            if (preg_match($kind === 'block' ? self::BLOCK_NAME : self::SHORTCODE_NAME, $name) !== 1) {
                $errors[] = $kind === 'block'
                    ? __('A block’s name is its namespace and name, such as stackable/notification, in lower-case letters, digits and hyphens.')
                    : __('A shortcode’s name is letters, digits, hyphens and underscores, such as ad_inserter.');

                continue;
            }

            if (! isset($cards[$card])) {
                $errors[] = __('“:name” becomes the card :card, which the plugin doesn’t declare under cards.', ['name' => $name, 'card' => $card]);
            } elseif (! in_array(self::ARTICLES, $cards[$card], true)) {
                $errors[] = __('“:name” becomes the card :card, which must be allowed in articles: its places must include articles.', ['name' => $name, 'card' => $card]);
            }

            if (isset($seen["{$kind}:{$name}"])) {
                $errors[] = __('Two entries take over the same :kind, :name.', ['kind' => $kind, 'name' => $name]);
            }

            $seen["{$kind}:{$name}"] = true;
        }

        return $errors;
    }

    /**
     * The consent's line naming what the plugin takes over; none when it
     * takes over nothing.
     *
     * @return list<string>
     */
    public static function consentWords(Manifest $manifest): array
    {
        $names = array_values(array_unique(array_column(self::of($manifest), 'name')));

        return $names === [] ? [] : [PluginWords::importedBlocks($names)];
    }

    /**
     * The places each of the plugin's declared cards may be put, by card id;
     * a card that names none is for theme regions only.
     *
     * @param  array<string, mixed>  $contributes
     *
     * @return array<string, list<string>>
     */
    private static function cards(array $contributes): array
    {
        $cards = [];

        foreach (is_array($contributes['cards'] ?? null) ? $contributes['cards'] : [] as $card) {
            if (is_array($card) && is_string($card['id'] ?? null)) {
                $places = is_array($card['places'] ?? null) ? array_values(array_filter($card['places'], is_string(...))) : ['regions'];
                $cards[$card['id']] = $places;
            }
        }

        return $cards;
    }
}
