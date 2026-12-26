<?php

/**
 * The sorts readers may choose on the site's lists (issue 609): Newest, Most
 * read and A to Z, for each of the latest posts, the archives and the author
 * pages, set in Settings › Home page and lists, and what "Most read" means in days. Most
 * read is offered only while a figures source is chosen. The first ticked of
 * Newest, Most read, A to Z is the one a list shows without a choice.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures;

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Plugins\PluginAccess;
use App\Domain\Settings\ReadingSettingsGroup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;

final class ListSorts
{
    public const string NEWEST = 'newest';

    public const string MOST_READ = 'most-read';

    public const string A_TO_Z = 'a-z';

    /** Every sort, in the order the first ticked is chosen. */
    public const array ALL = [self::NEWEST, self::MOST_READ, self::A_TO_Z];

    /** The lists a site chooses sorts for, with the setting that holds each. */
    public const array LISTS = [
        'latest' => 'sorts_latest',
        'archives' => 'sorts_archives',
        'authors' => 'sorts_authors',
    ];

    /** The query parameter a reader's choice travels in. */
    public const string PARAMETER = 'sort';

    /** The setting holding what Most read means, 7 or 30 days. */
    public const string DAYS = 'most_read_days';

    /**
     * The settings of the Sorting on lists section, for the Reading group.
     *
     * @return list<Setting>
     */
    public static function readingSettings(): array
    {
        $options = [self::NEWEST => 'Newest', self::MOST_READ => 'Most read', self::A_TO_Z => 'A to Z'];
        $note = ' The first ticked of Newest, Most read and A to Z shows first. Most read needs a figures source, chosen in Plugins › Provider choices; without one it is ignored.';

        return [
            Setting::multiselect('sorts_latest', 'Sorting on the latest posts', 'The sorts readers may choose on the home page’s or the posts page’s list of the latest items.'.$note, '1.23.0', $options)
                ->default([self::NEWEST]),
            Setting::multiselect('sorts_archives', 'Sorting on archives', 'The sorts readers may choose on archives: a category, a tag, a date or a type’s own archive.'.$note, '1.23.0', $options)
                ->default([self::NEWEST]),
            Setting::multiselect('sorts_authors', 'Sorting on author pages', 'The sorts readers may choose on an author’s page.'.$note, '1.23.0', $options)
                ->default([self::NEWEST]),
            Setting::select(self::DAYS, 'Most read means', 'How far back views are counted for the Most read sort.', '1.23.0', ['days-7' => 'The last 7 days', 'days-30' => 'The last 30 days'])
                ->default('days-7'),
        ];
    }

    /**
     * Marks Most read as not available in each sorts field of the Reading group while no figures source is chosen: the form draws it greyed and unticked with the reason, and a list's earlier choice rides along unchanged. `href` is the Provider choices page for people who may manage plugins, else null.
     *
     * @param  list<array<string, mixed>>  $fields
     *
     * @return list<array<string, mixed>>
     */
    public static function withUnavailable(string $group, array $fields): array
    {
        if ($group !== 'reading' || app(FiguresSource::class)->collecting()) {
            return $fields;
        }

        $href = request()->user()?->can(PluginAccess::MANAGE) === true ? route('plugins.slots', absolute: false) : null;

        foreach ($fields as $index => $field) {
            if (in_array($field['key'], self::LISTS, true)) {
                $fields[$index]['unavailable'] = [
                    self::MOST_READ => [
                        'reason' => __('“Most read” needs figures from a source.'),
                        'linkLabel' => $href === null ? null : __('Choose one on Plugins › Provider choices.'),
                        'href' => $href,
                    ],
                ];
            }
        }

        return $fields;
    }

    /**
     * The sorts a list allows, in the order Newest, Most read, A to Z: the ones ticked for it, without Most read while no figures source is chosen, and Newest when nothing is left.
     *
     * @return list<string>
     */
    public static function allowed(string $list): array
    {
        $ticked = app(SettingsReader::class)->stringList(ReadingSettingsGroup::KEY, self::LISTS[$list] ?? self::LISTS['latest']);
        // The slot is read only when the site ticked Most read, so a site that didn't pays no statement for it.
        $collecting = in_array(self::MOST_READ, $ticked, true) && app(FiguresSource::class)->collecting();
        $allowed = array_values(array_filter(self::ALL, fn (string $sort): bool => in_array($sort, $ticked, true) && ($sort !== self::MOST_READ || $collecting)));

        return $allowed === [] ? [self::NEWEST] : $allowed;
    }

    /**
     * The sort a list draws: the one asked for when the list allows it, else the list's first.
     */
    public static function chosen(string $list, ?string $asked): string
    {
        $allowed = self::allowed($list);

        return $asked !== null && in_array($asked, $allowed, true) ? $asked : $allowed[0];
    }

    /**
     * Days Most read counts, 7 or 30.
     */
    public static function days(): int
    {
        return app(SettingsReader::class)->string(ReadingSettingsGroup::KEY, self::DAYS) === 'days-30' ? 30 : 7;
    }

    /**
     * Orders a listing's query by the sort the reader chose for this list. Most read sums the cached days; ties and every other sort fall back to newest, so the order is always total.
     */
    public static function order(Builder $query, string $list): Builder
    {
        $sort = self::chosen($list, self::asked());

        if ($sort === self::MOST_READ) {
            // The page changes when the sync brings new numbers.
            app(RenderRecord::class)->tag(PageTags::FIGURES);
            $from = CarbonImmutable::now(app(SettingsReader::class)->string('general', 'timezone'))->startOfDay()->subDays(self::days() - 1)->toDateString();

            return $query
                ->orderByRaw('(SELECT COALESCE(SUM(item_figures.views), 0) FROM item_figures WHERE item_figures.item_id = contents.id AND item_figures.day >= ?::date) DESC', [$from])
                ->orderByDesc('contents.published_at')->orderByDesc('contents.id');
        }

        if ($sort === self::A_TO_Z) {
            return $query->orderByRaw('lower(contents.title) ASC')->orderBy('contents.id');
        }

        return $query->orderByDesc('contents.published_at')->orderByDesc('contents.id');
    }

    /**
     * What the theme is told of the sorts: the one in force and each one allowed with its address, or null when the site allows only one.
     *
     * @return array{current: string, options: list<array{key: string, label: string, url: string, current: bool}>}|null
     */
    public static function view(string $list, string $base): ?array
    {
        $allowed = self::allowed($list);

        if (count($allowed) < 2) {
            return null;
        }

        $current = self::chosen($list, self::asked());
        $labels = [self::NEWEST => __('Newest'), self::MOST_READ => __('Most read'), self::A_TO_Z => __('A to Z')];

        return [
            'current' => $current,
            'options' => array_map(fn (string $sort): array => [
                'key' => $sort,
                'label' => $labels[$sort],
                'url' => $sort === $allowed[0] ? $base : $base.(str_contains($base, '?') ? '&' : '?').self::PARAMETER.'='.$sort,
                'current' => $sort === $current,
            ], $allowed),
        ];
    }

    /**
     * The query string that keeps the reader's sort on every page of the list: empty for the list's own first sort.
     */
    public static function query(string $list): string
    {
        $current = self::chosen($list, self::asked());

        return $current === self::allowed($list)[0] ? '' : '?'.self::PARAMETER.'='.$current;
    }

    /**
     * The sort the request names, as a string, or null.
     */
    private static function asked(): ?string
    {
        $asked = request()->query(self::PARAMETER);

        return is_string($asked) ? $asked : null;
    }
}
