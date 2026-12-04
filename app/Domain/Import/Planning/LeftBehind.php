<?php

/**
 * The kinds of WordPress content a person left behind on Import › Choose
 * (issue 656): which kinds, the phase keys those kinds skip, and the counts
 * kept for the report. Missing left means bring everything.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Planning;

final readonly class LeftBehind
{
    /**
     * Every kind a live site may leave behind, in the plan's order.
     *
     * @var list<string>
     */
    public const array LIVE = [
        'posts', 'pages', 'media', 'categories', 'tags', 'people', 'comments', 'menus', 'redirects', 'settings',
    ];

    /**
     * Every kind an export file may leave behind (no redirects or settings).
     *
     * @var list<string>
     */
    public const array FILE = [
        'posts', 'pages', 'media', 'categories', 'tags', 'people', 'comments', 'menus',
    ];

    /**
     * The phases each kind skips when left behind. Kinds that only filter
     * inside a shared phase (posts, pages, media, categories, tags) are
     * absent here.
     *
     * @var array<string, list<string>>
     */
    private const array PHASES = [
        'people' => ['users', 'authors-waiting'],
        'comments' => ['comments', 'comment-pages', 'comment-counts'],
        'menus' => ['menus', 'unplaced-menus'],
        'redirects' => ['redirects'],
        'settings' => ['settings'],
    ];

    /**
     * Labels for the report and the plan summary.
     *
     * @var array<string, string>
     */
    public const array LABELS = [
        'posts' => 'Posts',
        'pages' => 'Pages',
        'media' => 'Media files',
        'categories' => 'Categories',
        'tags' => 'Tags',
        'people' => 'People',
        'comments' => 'Comments',
        'menus' => 'Menus',
        'redirects' => 'Redirects',
        'settings' => 'Site settings',
    ];

    /**
     * @param  list<string>  $kinds
     * @param  array<string, int|null>  $counts
     */
    private function __construct(
        private array $kinds,
        private array $counts,
    ) {}

    /**
     * What a run's choices leave behind: the left list, or nothing when an
     * older run never stored one.
     *
     * @param  array<string, mixed>  $choices
     */
    public static function of(array $choices): self
    {
        $left = $choices['left'] ?? null;
        $kinds = [];

        if (is_array($left)) {
            foreach ($left as $kind) {
                if (is_string($kind) && $kind !== '' && ! in_array($kind, $kinds, true)) {
                    $kinds[] = $kind;
                }
            }
        }

        $counts = [];
        $stored = $choices['left_counts'] ?? null;

        if (is_array($stored)) {
            foreach ($stored as $kind => $count) {
                if (is_string($kind) && (is_int($count) || $count === null)) {
                    $counts[$kind] = $count;
                }
            }
        }

        return new self($kinds, $counts);
    }

    /**
     * Whether this kind was left behind.
     */
    public function has(string $kind): bool
    {
        return in_array($kind, $this->kinds, true);
    }

    /**
     * The kinds left behind, in the plan's order.
     *
     * @return list<string>
     */
    public function kinds(): array
    {
        return $this->kinds;
    }

    /**
     * Whether anything was left behind.
     */
    public function any(): bool
    {
        return $this->kinds !== [];
    }

    /**
     * Phase keys the engine skips for these kinds.
     *
     * @return list<string>
     */
    public function phaseKeys(): array
    {
        $keys = [];

        foreach ($this->kinds as $kind) {
            foreach (self::PHASES[$kind] ?? [] as $key) {
                if (! in_array($key, $keys, true)) {
                    $keys[] = $key;
                }
            }
        }

        return $keys;
    }

    /**
     * Counts kept for the report, keyed by kind.
     *
     * @return array<string, int|null>
     */
    public function counts(): array
    {
        $out = [];

        foreach ($this->kinds as $kind) {
            $out[$kind] = $this->counts[$kind] ?? null;
        }

        return $out;
    }

    /**
     * Rows for the report's "Left behind by your choice" section.
     *
     * @return list<array{key: string, label: string, count: int|null}>
     */
    public function report(): array
    {
        return array_map(fn (string $kind): array => [
            'key' => $kind,
            'label' => self::LABELS[$kind] ?? $kind,
            'count' => $this->counts[$kind] ?? null,
        ], $this->kinds);
    }
}
