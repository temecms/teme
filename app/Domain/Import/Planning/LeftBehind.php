<?php

/**
 * The kinds of WordPress content a person left behind on Import › Choose
 * (issue 656): which kinds, the phase keys those kinds skip, and the counts
 * kept for the report. Missing left means bring everything.
 *
 * @package Teme
 * @since   1.13.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Planning;

use App\Domain\Import\Phases\Content\ChoosePostsStep;
use App\Domain\Types\CoreTypes;

final readonly class LeftBehind
{
    /** The kind for the core post type's items. */
    public const string POSTS = 'posts';

    /** The kind for the core page type's items. */
    public const string PAGES = 'pages';

    /** The kind for the media library's files. */
    public const string MEDIA = 'media';

    /** The kind for the core category taxonomy's terms. */
    public const string CATEGORIES = 'categories';

    /** The kind for the core tag taxonomy's terms. */
    public const string TAGS = 'tags';

    /** The kind for the old site's people. */
    public const string PEOPLE = 'people';

    /** The kind for readers' comments. */
    public const string COMMENTS = 'comments';

    /** The kind for menus. */
    public const string MENUS = 'menus';

    /** The kind for the old site's redirect rules (a live site only). */
    public const string REDIRECTS = 'redirects';

    /** The kind for the old site's settings (a live site only). */
    public const string SETTINGS = 'settings';

    /**
     * Every kind a live site may leave behind, in the plan's order.
     *
     * @var list<string>
     */
    public const array LIVE = [
        self::POSTS, self::PAGES, self::MEDIA, self::CATEGORIES, self::TAGS, self::PEOPLE, self::COMMENTS, self::MENUS, self::REDIRECTS, self::SETTINGS,
    ];

    /**
     * Every kind an export file may leave behind (no redirects or settings).
     *
     * @var list<string>
     */
    public const array FILE = [
        self::POSTS, self::PAGES, self::MEDIA, self::CATEGORIES, self::TAGS, self::PEOPLE, self::COMMENTS, self::MENUS,
    ];

    /**
     * The phases each kind skips when left behind. Kinds that only filter
     * inside a shared phase (posts, pages, media, categories, tags) are
     * absent here.
     *
     * @var array<string, list<string>>
     */
    private const array PHASES = [
        self::PEOPLE => ['users', 'authors-waiting'],
        self::COMMENTS => ['comments', 'fediverse-replies', 'comment-counts', 'comment-pages'],
        self::MENUS => ['menus', 'unplaced-menus'],
        self::REDIRECTS => ['redirects'],
        self::SETTINGS => ['settings'],
    ];

    /**
     * Labels for the report and the plan summary.
     *
     * @var array<string, string>
     */
    public const array LABELS = [
        self::POSTS => 'Posts',
        self::PAGES => 'Pages',
        self::MEDIA => 'Media files',
        self::CATEGORIES => 'Categories',
        self::TAGS => 'Tags',
        self::PEOPLE => 'People',
        self::COMMENTS => 'Comments',
        self::MENUS => 'Menus',
        self::REDIRECTS => 'Redirects',
        self::SETTINGS => 'Site settings',
    ];

    /**
     * A kind's label in the admin's language, or the kind itself when Teme has no label for it.
     */
    public static function label(string $kind): string
    {
        return array_key_exists($kind, self::LABELS) ? __(self::LABELS[$kind]) : $kind;
    }

    /**
     * @param  list<string>  $kinds
     * @param  array<string, int|null>  $counts
     * @param  list<string>|null  $categories  the slugs of the only categories whose posts come, or null for every one
     */
    private function __construct(
        private array $kinds,
        private array $counts,
        private ?array $categories = null,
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

        $categories = is_array($choices['categories'] ?? null) ? array_values(array_filter($choices['categories'], fn (mixed $slug): bool => is_string($slug) && $slug !== '')) : [];

        return new self($kinds, $counts, $categories === [] || in_array(self::POSTS, $kinds, true) ? null : $categories);
    }

    /**
     * The slugs of the only categories whose posts come (issue 1325), or
     * null when every post does, or none.
     *
     * @return list<string>|null
     */
    public function categories(): ?array
    {
        return $this->categories;
    }

    /**
     * The plugins' data a run's plan said stays on the old site, as kept when
     * the run started; none for an older run.
     *
     * @param  array<string, mixed>  $choices
     *
     * @return list<array{key: string, title: string, line: string}>
     */
    public static function notImported(array $choices): array
    {
        $rows = [];

        foreach (is_array($choices['not_imported'] ?? null) ? $choices['not_imported'] : [] as $row) {
            if (is_array($row) && is_string($row['key'] ?? null) && is_string($row['title'] ?? null) && is_string($row['line'] ?? null)) {
                $rows[] = ['key' => $row['key'], 'title' => $row['title'], 'line' => $row['line']];
            }
        }

        return $rows;
    }

    /**
     * Whether this kind was left behind.
     */
    public function has(string $kind): bool
    {
        return in_array($kind, $this->kinds, true);
    }

    /**
     * Whether the core post type was left behind.
     */
    public function hasPosts(): bool
    {
        return $this->has(self::POSTS);
    }

    /**
     * Whether the core page type was left behind.
     */
    public function hasPages(): bool
    {
        return $this->has(self::PAGES);
    }

    /**
     * Whether categories were left behind.
     */
    public function hasCategories(): bool
    {
        return $this->has(self::CATEGORIES);
    }

    /**
     * Whether tags were left behind.
     */
    public function hasTags(): bool
    {
        return $this->has(self::TAGS);
    }

    /**
     * Whether a Teme content type key was left behind on Choose.
     */
    public function hasContentType(string $typeKey): bool
    {
        return match ($typeKey) {
            CoreTypes::POST => $this->hasPosts(),
            CoreTypes::PAGE => $this->hasPages(),
            default => false,
        };
    }

    /**
     * Whether a Teme taxonomy key was left behind on Choose.
     */
    public function hasTaxonomy(string $taxonomyKey): bool
    {
        return match ($taxonomyKey) {
            CoreTypes::CATEGORY => $this->hasCategories(),
            CoreTypes::TAG => $this->hasTags(),
            default => false,
        };
    }

    /**
     * Whether a WordPress term taxonomy name was left behind on Choose.
     */
    public function hasWordPressTaxonomy(string $wordpressTaxonomy): bool
    {
        return match ($wordpressTaxonomy) {
            CoreTypes::CATEGORY => $this->hasCategories(),
            'post_tag' => $this->hasTags(),
            default => false,
        };
    }

    /**
     * The posts and pages kinds left behind, for notes that name those two.
     *
     * @return list<string>
     */
    public function contentKindsLeft(): array
    {
        $kinds = [];

        if ($this->hasPosts()) {
            $kinds[] = self::POSTS;
        }

        if ($this->hasPages()) {
            $kinds[] = self::PAGES;
        }

        return $kinds;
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

        // Nothing to choose from when every category comes.
        if ($this->categories === null) {
            $keys[] = ChoosePostsStep::KEY;
        }

        return $keys;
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
            'label' => self::label($kind),
            'count' => $this->counts[$kind] ?? null,
        ], $this->kinds);
    }
}
