<?php

/**
 * Teme SEO's own pages: the audit, the links report, titles and
 * descriptions, and Search Console. Reads come from the plugin's own
 * tables; a save goes through Teme's content door as the person editing,
 * with the editor's own checks.
 *
 * @package teme/seo
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Seo\Area;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\AreaPeriod;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\HasAreaEarliest;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemChanges;
use Teme\Contracts\Content\QueueQuery;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Lists\Cell;
use Teme\Seo\Checks\BuiltInChecks;
use Teme\Seo\Keywords\Keyword;
use Teme\Seo\Storage\ItemIndex;
use Teme\Seo\Storage\SearchFigures;

final readonly class SeoArea implements HasAreaEarliest, PluginArea
{
    /** The most unpublished items a table looks through for one person. */
    private const int MOST_DRAFTS = 5000;

    public function __construct(
        private ItemIndex $index,
        private SearchFigures $search,
        private ContentReader $reader,
        private ContentWriter $writer,
    ) {}

    /**
     * Returns the audit's totals, or Search Console's over the period, with
     * their change from the one before.
     */
    public function figures(string $page, string $block, AreaContext $context): array
    {
        if ($block === 'search-totals') {
            return $this->searchTotals($context->period);
        }

        $published = $this->index->query()->whereRaw(BuiltInChecks::published('i'));

        if ($block === 'featured') {
            return [
                'no-featured-image' => Figure::number((clone $published)->whereRaw("i.problems @> '\"no-featured-image\"'::jsonb")->count()),
            ];
        }

        return [
            'published' => Figure::number((clone $published)->count()),
            'problems' => Figure::number((clone $published)->where('i.problem_count', '>', 0)->count()),
            'orphaned' => Figure::number((clone $published)->whereRaw("i.problems @> '\"orphaned\"'::jsonb")->count()),
            'cornerstone' => Figure::number((clone $published)->where('i.cornerstone', true)->count()),
        ];
    }

    /**
     * Returns Search Console's clicks or impressions over the period, a
     * point a day, a week or a month, as the period asks. Each series has
     * its own chart so the smaller line isn't flattened.
     */
    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        $points = [];

        foreach ($this->daysOf($context->period) as $day) {
            $label = self::label($day['day'], $context->period?->unit);
            $points[$label] ??= ['clicks' => 0, 'impressions' => 0];
            $points[$label]['clicks'] += $day['clicks'];
            $points[$label]['impressions'] += $day['impressions'];
        }

        $labels = array_map(strval(...), array_keys($points));

        return match ($block) {
            'search-impressions' => new Chart($labels, ['impressions' => array_column($points, 'impressions')]),
            default => new Chart($labels, ['clicks' => array_column($points, 'clicks')]),
        };
    }

    /**
     * Returns the first day Search Console's figures are kept for, so "All
     * time" is offered.
     */
    public function earliest(AreaContext $context): ?string
    {
        return $this->search->earliest();
    }

    /**
     * Returns one page of items, of the links report, or of Search Console's
     * top searches or pages.
     */
    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        return match ($record) {
            'search' => $this->searchRows($query),
            'link' => $this->linkRows($query),
            default => $this->itemRows($record, $query, $context->personId),
        };
    }

    /**
     * Returns an item's title, search fields and cornerstone mark, read from
     * its draft for the person editing, or null when they may not edit it.
     */
    public function values(string $record, string $id, AreaContext $context): ?array
    {
        // Search Console rows are a report, not a form: there is nothing to edit.
        if ($record === 'search') {
            return null;
        }

        try {
            $snapshot = $this->reader->draft($id, $context->personId);
        } catch (ReadRefused) {
            return null;
        }

        $values = ['title' => $snapshot->item->title, 'cornerstone' => $this->index->isCornerstone($id)];

        if ($record !== 'link') {
            $values['seo_title'] = is_string($snapshot->fields['seo_title'] ?? null) ? $snapshot->fields['seo_title'] : '';
            $values[Keyword::FIELD] = Keyword::of($snapshot->own)->words ?? '';
            $values['meta_description'] = is_string($snapshot->fields['meta_description'] ?? null) ? $snapshot->fields['meta_description'] : '';
        }

        return $values;
    }

    /**
     * Saves an item's title and search fields as a new revision of its
     * draft, through Teme's content door as the person editing, and its
     * cornerstone mark in Teme SEO's index.
     */
    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        if ($record === 'search' || $id === null) {
            throw new WriteRefused(__('Search Console’s figures can’t be changed here.'));
        }

        try {
            $snapshot = $this->reader->draft($id, $context->personId);
        } catch (ReadRefused $refused) {
            throw new WriteRefused($refused->getMessage());
        }

        $title = is_string($values['title'] ?? null) ? trim($values['title']) : $snapshot->item->title;
        $fields = [];

        foreach (['seo_title', 'meta_description'] as $handle) {
            if (! array_key_exists($handle, $values)) {
                continue;
            }

            $value = is_string($values[$handle]) ? trim($values[$handle]) : '';
            $stored = is_string($snapshot->fields[$handle] ?? null) ? $snapshot->fields[$handle] : '';

            if ($value !== $stored) {
                $fields[$handle] = $value === '' ? null : $value;
            }
        }

        $own = null;

        if (array_key_exists(Keyword::FIELD, $values)) {
            $keyword = is_string($values[Keyword::FIELD]) ? trim($values[Keyword::FIELD]) : '';

            if ($keyword !== (Keyword::of($snapshot->own)->words ?? '')) {
                if (! in_array($snapshot->item->type, Keyword::TYPES, true)) {
                    throw new WriteRefused(__('Only posts and pages have a target keyword.'));
                }

                $own = [Keyword::FIELD => $keyword === '' ? null : $keyword];
            }
        }

        $changed = false;

        if ($title !== $snapshot->item->title || $fields !== [] || $own !== null) {
            $this->writer->change($snapshot->item, new ItemChanges(
                title: $title !== $snapshot->item->title ? $title : null,
                fields: $fields !== [] ? $fields : null,
                own: $own,
            ), $context->personId);
            $changed = true;
        }

        if (array_key_exists('cornerstone', $values) && (bool) $values['cornerstone'] !== $this->index->isCornerstone($id)) {
            $this->index->remember($snapshot->item, stale: false);
            $this->index->markCornerstone($id, (bool) $values['cornerstone']);
            $changed = true;
        }

        return new Saved($id, $changed);
    }

    /**
     * Teme SEO's tables offer no row action but edit.
     */
    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        throw new WriteRefused(__('Teme SEO’s pages have no such action.'));
    }

    /**
     * Search Console's totals over the period, each with its change from the
     * period before when every day of that one is kept. Google is about two
     * days behind, so as many days are left off the end of the one before.
     *
     * @return array<string, Figure>
     */
    private function searchTotals(?AreaPeriod $period): array
    {
        $days = $this->daysOf($period);

        if ($days === []) {
            return [];
        }

        $current = self::totals($days);
        $before = $period === null || ! $period->compares ? null : $this->totalsBefore($period, $days[count($days) - 1]['day']);
        $change = fn (float $now, ?float $then): ?float => $then !== null && $then > 0 ? round(($now - $then) / $then, 4) : null;

        // Position: lower is better, so flip the sign for core's up/down colouring.
        $positionChange = $change($current['position'], $before['position'] ?? null);

        return [
            'clicks' => Figure::number($current['clicks'], $change($current['clicks'], $before['clicks'] ?? null)),
            'impressions' => Figure::number($current['impressions'], $change($current['impressions'], $before['impressions'] ?? null)),
            'ctr' => Figure::percent($current['ctr'], $change($current['ctr'], $before['ctr'] ?? null)),
            'position' => Figure::number(round($current['position'], 1), $positionChange === null ? null : -$positionChange),
        ];
    }

    /**
     * The totals of the period before, or null when its first days aren't kept.
     *
     * @return array{clicks: int, impressions: int, ctr: float, position: float}|null
     */
    private function totalsBefore(AreaPeriod $period, string $lastDay): ?array
    {
        $earliest = $this->search->earliest();

        if ($earliest === null || $earliest > $period->compareStart) {
            return null;
        }

        $missing = (int) (new DateTimeImmutable($lastDay))->diff(new DateTimeImmutable($period->end))->days;
        $end = (new DateTimeImmutable($period->compareEnd))->modify("-{$missing} days")->format('Y-m-d');

        return self::totals($this->search->between($period->compareStart, $end));
    }

    /**
     * The kept days of the period, or the last 28 when there is none.
     *
     * @return list<array{day: string, clicks: int, impressions: int, position: float}>
     */
    private function daysOf(?AreaPeriod $period): array
    {
        return $period === null ? $this->search->days(28) : $this->search->between($period->start, $period->end);
    }

    /**
     * The chart label a day falls under: itself, its week's Monday, or its month.
     */
    private static function label(string $day, ?string $unit): string
    {
        return match ($unit) {
            AreaPeriod::UNIT_WEEK => (new DateTimeImmutable($day))->modify('monday this week')->format('Y-m-d'),
            AreaPeriod::UNIT_MONTH => substr($day, 0, 7),
            default => $day,
        };
    }

    /**
     * The sums of these days, their click rate, and their position weighted by impressions.
     *
     * @param  list<array{day: string, clicks: int, impressions: int, position: float}>  $days
     *
     * @return array{clicks: int, impressions: int, ctr: float, position: float}
     */
    private static function totals(array $days): array
    {
        $clicks = array_sum(array_column($days, 'clicks'));
        $impressions = array_sum(array_column($days, 'impressions'));
        $weighted = array_sum(array_map(fn (array $day): float => $day['position'] * $day['impressions'], $days));

        return [
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr' => $impressions > 0 ? $clicks / $impressions : 0.0,
            'position' => $impressions > 0 ? $weighted / $impressions : 0.0,
        ];
    }

    /**
     * One page of items for the audit, or for titles and descriptions; each
     * row carries both tables' cells. Problems come from what the index job stored.
     */
    private function itemRows(string $record, TableQuery $query, string $personId): RowPage
    {
        $editable = $this->editableDrafts($personId);
        $builder = $this->index->query()
            ->where('i.trashed', false)
            // A draft shows only to a person who may edit it, as core's own queue shows it.
            ->where(fn (Builder $visible) => $visible->where('i.status', 'published')->orWhereIn('i.id', $editable));
        $this->search($builder, $query->search);
        $check = $query->filters['check'] ?? null;
        $missing = $query->filters['missing'] ?? null;
        $status = $query->filters['status'] ?? null;
        $cornerstone = ($query->filters['cornerstone'] ?? null) === 'yes';
        // The audit with nothing chosen lists published items that have a problem.
        // Titles and descriptions, a record of its own, lists every item.
        $auditDefault = $record === 'item' && $check === null && $missing === null && $status === null && ! $cornerstone;

        if ($auditDefault || $check !== null || $cornerstone) {
            $builder->whereRaw(BuiltInChecks::published('i'));
        }

        if ($auditDefault || $check === 'any') {
            $builder->where('i.problem_count', '>', 0);
        } elseif ($check !== null && array_key_exists($check, BuiltInChecks::conditions())) {
            $builder->whereRaw('i.problems @> ?::jsonb', [json_encode($check)]);
        }

        if ($cornerstone) {
            $builder->where('i.cornerstone', true);
        }

        match ($missing) {
            'seo-title' => $builder->whereRaw("coalesce(i.seo_title, '') = ''"),
            'keyword' => $builder->where('i.keyword_state', 'none')->whereIn('i.type', Keyword::TYPES),
            'description' => $builder->whereRaw("coalesce(i.meta_description, '') = ''"),
            default => null,
        };

        match ($status) {
            'published' => $builder->where('i.status', 'published'),
            'unpublished' => $builder->where('i.status', '<>', 'published'),
            default => null,
        };

        $total = (clone $builder)->count();
        $direction = $query->sort === 'count' && $query->direction === 'asc' ? 'asc' : 'desc';
        $builder->select('i.*')
            ->when($record === 'item', fn (Builder $audit) => $audit->orderByRaw('case when '.BuiltInChecks::published('i').' then i.problem_count else -1 end '.$direction))
            ->orderBy('i.title')
            ->orderBy('i.id');

        $labels = BuiltInChecks::labels();
        $rows = [];

        foreach ($builder->forPage($query->page, $query->perPage)->get() as $row) {
            $stored = is_string($row->problems ?? null) ? json_decode($row->problems, true) : ($row->problems ?? []);
            $stored = is_array($stored) ? $stored : [];
            $failing = [];

            foreach (array_keys($labels) as $id) {
                // Featured image is its own figure; it never counts as a listed problem.
                if ($id === 'no-featured-image' || ! in_array($id, $stored, true)) {
                    continue;
                }

                $failing[] = $labels[$id];
            }

            $rows[] = new Row((string) $row->id, [
                'title' => Cell::text((string) $row->title),
                'type' => Cell::type((string) $row->type),
                'status' => self::status((string) $row->status),
                'problems' => Cell::text($row->status !== 'published' ? __('Checked once published') : ($failing === [] ? __('None') : implode(', ', $failing))),
                'count' => Cell::number((int) ($row->problem_count ?? count($failing))),
                'keyword' => Cell::text((string) $row->keyword),
                'seo-title' => Cell::text((string) ($row->seo_title ?? '')),
                'description' => Cell::text((string) ($row->meta_description ?? '')),
            ]);
        }

        return new RowPage($rows, $total);
    }

    /**
     * The IDs of the unpublished items this person may edit, as core's
     * queue lists them, up to the most a table looks through.
     *
     * @return list<string>
     */
    private function editableDrafts(string $personId): array
    {
        $ids = [];
        $after = null;

        do {
            try {
                $page = $this->reader->queue(new QueueQuery(after: $after, limit: 200), $personId);
            } catch (ReadRefused) {
                return [];
            }

            foreach ($page->items as $item) {
                $ids[] = $item->item->id;
            }

            $after = $page->next;
        } while ($after !== null && count($ids) < self::MOST_DRAFTS);

        return $ids;
    }

    /**
     * One page of the links report: published items with how many link in
     * and out, the orphaned ones alone unless every item is asked for,
     * cornerstone items first.
     */
    private function linkRows(TableQuery $query): RowPage
    {
        $builder = $this->index->query()->whereRaw(BuiltInChecks::published('i'));
        $this->search($builder, $query->search);

        if (($query->filters['show'] ?? 'orphaned') === 'orphaned') {
            $builder->whereRaw(BuiltInChecks::conditions()['orphaned']);
        }

        if (($query->filters['cornerstone'] ?? null) === 'yes') {
            $builder->where('i.cornerstone', true);
        }

        $total = (clone $builder)->count();
        $direction = $query->direction === 'asc' ? 'asc' : 'desc';
        $builder->select('i.*')->orderByDesc('i.cornerstone');

        if ($query->sort === 'links-out') {
            $builder->orderBy('i.links_out', $direction);
        } elseif ($query->sort === 'links-in') {
            $builder->orderByRaw('(select count(*) from seo_links l join seo_items s on s.id = l.source_id where l.target_id = i.id and l.source_id <> i.id and '.BuiltInChecks::published('s').') '.$direction);
        }

        $page = $builder->orderBy('i.title')->orderBy('i.id')->forPage($query->page, $query->perPage)->get();
        $linksIn = $this->index->linksIn(array_map(fn (object $row): string => (string) $row->id, $page->all()));
        $rows = [];

        foreach ($page as $row) {
            $rows[] = new Row((string) $row->id, [
                'title' => Cell::text((string) $row->title),
                'type' => Cell::type((string) $row->type),
                'cornerstone' => (bool) $row->cornerstone ? Cell::badge(__('Cornerstone'), 'info') : Cell::text(''),
                'links-in' => Cell::number($linksIn[(string) $row->id] ?? 0),
                'links-out' => Cell::number((int) $row->links_out),
            ]);
        }

        return new RowPage($rows, $total);
    }

    /**
     * One page of Search Console's top searches or top pages.
     */
    private function searchRows(TableQuery $query): RowPage
    {
        $kind = ($query->filters['show'] ?? null) === 'pages' ? 'page' : 'query';
        $found = $this->search->rows($kind, $query->search, $query->sort, $query->direction, $query->page, $query->perPage);

        return new RowPage(array_map(fn (array $row): Row => new Row($kind.'-'.$row['id'], [
            'key' => Cell::text($row['key']),
            'clicks' => Cell::number($row['clicks']),
            'impressions' => Cell::number($row['impressions']),
            'position' => Cell::number($row['position']),
        ]), $found['rows']), $found['total']);
    }

    /**
     * Narrows the query to items whose title, SEO title, description or target keyword holds the words.
     */
    private function search(Builder $builder, string $search): void
    {
        $words = trim($search);

        if ($words === '') {
            return;
        }

        $like = '%'.addcslashes($words, '%_\\').'%';
        $builder->where(fn (Builder $query) => $query->where('i.title', 'ilike', $like)->orWhere('i.seo_title', 'ilike', $like)->orWhere('i.meta_description', 'ilike', $like)->orWhere('i.keyword', 'ilike', $like));
    }

    /**
     * An item's status as a badge.
     */
    private static function status(string $status): Cell
    {
        return match ($status) {
            'published' => Cell::badge(__('Published'), 'ok'),
            'scheduled' => Cell::badge(__('Scheduled'), 'info'),
            'review' => Cell::badge(__('In review'), 'warn'),
            default => Cell::badge(__('Draft'), 'neutral'),
        };
    }
}
