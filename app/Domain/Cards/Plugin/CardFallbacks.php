<?php

/**
 * The plain stand-in a plugin's card leaves on the public page while its
 * plugin is off: the text of one declared field, as a paragraph or a quote.
 * The stand-ins are kept in the plugin's consent when it is enabled, as card
 * attributes are, so a disabled plugin still says what its card showed.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards\Plugin;

use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Models\PluginRecord;

/**
 * Reads and declares the stand-ins for a plugin's cards: each card id maps to
 * the field whose text is drawn and the element it is drawn in
 * (docs/guides/developers/plugins/cards.md).
 */
final class CardFallbacks
{
    /**
     * The stand-in one of a plugin's cards keeps, as {field, as}, or null when
     * it declares none. Reads the consent whatever the plugin's state, so a
     * disabled plugin's card is still drawn as its stand-in.
     *
     * @return array{field: string, as: string}|null
     */
    public function forCard(string $key): ?array
    {
        [$code, $id] = array_pad(explode(':', $key, 2), 2, '');

        $consent = PluginRecord::query()->where('code', $code)->value('consent');
        $stored = is_array($consent) ? ($consent['cardFallbacks'][$id] ?? null) : null;

        if (! is_array($stored) || ! is_string($stored['field'] ?? null) || ! is_string($stored['as'] ?? null)) {
            return null;
        }

        return ['field' => $stored['field'], 'as' => $stored['as']];
    }

    /**
     * The stand-ins a manifest declares, by card id, for the consent to keep.
     *
     * @return array<string, array{field: string, as: string}>
     */
    public static function declared(Manifest $manifest): array
    {
        $stand = [];

        foreach (is_array($manifest->contributes()['cards'] ?? null) ? $manifest->contributes()['cards'] : [] as $card) {
            if (is_array($card) && is_string($card['id'] ?? null) && is_array($card['fallback'] ?? null)) {
                $stand[$card['id']] = ['field' => (string) ($card['fallback']['field'] ?? ''), 'as' => (string) ($card['fallback']['as'] ?? 'paragraph')];
            }
        }

        return $stand;
    }
}
