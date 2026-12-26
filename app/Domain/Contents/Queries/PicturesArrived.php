<?php

/**
 * What an import changed in an article while someone had it open (issue
 * 1361): when its pictures arrived, each card and field that shows one now
 * points at the file here. The editor takes these and goes on saving, since
 * no word of the article changed.
 *
 * @package Teme
 * @since   2.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Queries;

use App\Domain\Cards\BlockIds;
use App\Domain\Contents\Models\ContentRevision;

final class PicturesArrived
{
    /**
     * Returns what to change in the open article: each card's settings that
     * changed, by its ID, and each field's value before and now; or null when anything but an import's pictures and addresses changed
     * between the two revisions, which is someone's work.
     *
     * @return array{cards: array<string, array<string, mixed>>, fields: array<string, array{was: mixed, now: mixed}>}|null
     */
    public static function between(string $contentId, ?string $from, ?string $to): ?array
    {
        if ($from === null || $to === null || $from === $to) {
            return null;
        }

        $since = ContentRevision::query()->where('content_id', $contentId)->where('id', '>=', $from)->where('id', '<=', $to)->orderBy('id')->get(['id', 'kind', 'title', 'document', 'fields', 'terms']);
        $was = $since->first();
        $now = $since->last();

        if ($was === null || $now === null || $since->count() < 2 || $was->id !== $from || $now->id !== $to || $since->skip(1)->contains(fn (ContentRevision $revision): bool => $revision->kind !== 'import')) {
            return null;
        }

        $before = (array) $was->document;
        $after = (array) $now->document;

        // A catch-up brings an article's new words the same way: that is a change to show the person.
        if ($was->title !== $now->title || ! self::same($was->terms, $now->terms) || ! self::same(self::shape($before), self::shape($after))) {
            return null;
        }

        $old = self::cards($before);
        $cards = [];
        $fields = [];

        foreach (self::cards($after) as $id => $attrs) {
            $changed = array_filter($attrs, fn (mixed $value, string $key): bool => ! self::same($old[$id][$key] ?? null, $value), ARRAY_FILTER_USE_BOTH);

            if ($changed !== []) {
                $cards[$id] = $changed;
            }
        }

        foreach ((array) $now->fields as $handle => $value) {
            $previous = ((array) $was->fields)[$handle] ?? null;

            if (! self::same($previous, $value)) {
                $fields[$handle] = ['was' => $previous, 'now' => $value];
            }
        }

        return ['cards' => $cards, 'fields' => $fields];
    }

    /**
     * Whether two values are the same content, whatever order their keys are
     * in: "10.0" and "10" are not, as `==` would have it (issue 1549).
     */
    private static function same(mixed $one, mixed $other): bool
    {
        return BlockIds::same([$one], [$other]);
    }

    /**
     * The document with every node's settings and every link's address left
     * out: its words, their marks and the order of its cards.
     *
     * @param  array<array-key, mixed>  $node
     *
     * @return array<string, mixed>
     */
    private static function shape(array $node): array
    {
        return array_filter([
            'type' => $node['type'] ?? null,
            'text' => $node['text'] ?? null,
            'marks' => array_map(fn (mixed $mark): mixed => is_array($mark) ? ($mark['type'] ?? null) : null, is_array($node['marks'] ?? null) ? $node['marks'] : []),
            'content' => array_map(fn (mixed $child): array => is_array($child) ? self::shape($child) : [], is_array($node['content'] ?? null) ? $node['content'] : []),
        ]);
    }

    /**
     * Each card's settings, by its ID.
     *
     * @param  array<array-key, mixed>  $node
     *
     * @return array<string, array<string, mixed>>
     */
    private static function cards(array $node): array
    {
        $found = [];
        $attrs = $node['attrs'] ?? null;

        if (is_array($attrs) && is_string($attrs['id'] ?? null)) {
            $found[$attrs['id']] = $attrs;
        }

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            $found = [...$found, ...(is_array($child) ? self::cards($child) : [])];
        }

        return $found;
    }
}
