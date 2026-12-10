<?php

/**
 * Reads the figures cache for the screens (issue 609): the Views column of the
 * lists, the Views line of the editor, and Home's This week panel. It reads
 * only item_figures and the source's state, never the provider, so nothing
 * waits on it.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Queries;

use App\Domain\Figures\FiguresSource;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Slots\PluginSlots;
use App\Domain\Plugins\Slots\SlotProviders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\SettingsReader;

final readonly class FiguresReport
{
    /** The spans the lists and the editor offer, in days. */
    public const array SPANS = [7, 30];

    public function __construct(
        private FiguresSource $source,
        private SlotProviders $providers,
        private PluginRegistry $registry,
        private SettingsReader $settings,
    ) {}

    /**
     * Whether a figures source is chosen, so the screens draw figures at all.
     */
    public function collecting(): bool
    {
        return $this->source->collecting();
    }

    /**
     * Views over the last $days days, today included, for each of the items; an item with no rows is not in the answer.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, int>
     */
    public function viewsFor(array $ids, int $days): array
    {
        if ($ids === [] || ! $this->collecting()) {
            return [];
        }

        return DB::table('item_figures')
            ->whereIn('item_id', $ids)
            ->where('day', '>=', $this->today()->subDays($days - 1)->toDateString())
            ->groupBy('item_id')
            ->selectRaw('item_id, sum(views) as views')
            ->pluck('views', 'item_id')
            ->map(fn (mixed $views): int => (int) $views)
            ->all();
    }

    /**
     * An item's views over 7 and over 30 days for the editor's Publish section, or null with no source; zeros when it has none yet.
     *
     * @return array{week: int, month: int}|null
     */
    public function lineFor(string $id): ?array
    {
        if (! $this->collecting()) {
            return null;
        }

        return [
            'week' => $this->viewsFor([$id], 7)[$id] ?? 0,
            'month' => $this->viewsFor([$id], 30)[$id] ?? 0,
        ];
    }

    /**
     * Home's This week panel: views with the change on last week, visitors, a bar for each of the last seven days, the five most read items, and where the numbers come from.
     *
     * @return array{
     *   state: 'off'|'new'|'ok'|'failing',
     *   source: array{plugin: string, label: string}|null,
     *   freshness: 'live'|'minutes'|'hours'|null,
     *   asOf: string|null,
     *   failedAt: string|null,
     *   lastOkAt: string|null,
     *   views: int,
     *   previousViews: int,
     *   visitors: int|null,
     *   days: list<array{day: string, views: int, today: bool}>,
     *   top: list<array{id: string, title: string, views: int, url: string}>,
     *   zone: string
     * }
     */
    public function week(): array
    {
        $zone = $this->settings->string('general', 'timezone');
        $chosen = $this->providers->chosenFor(PluginSlots::FIGURES);
        $empty = [
            'state' => 'off', 'source' => null, 'freshness' => null, 'asOf' => null, 'failedAt' => null, 'lastOkAt' => null,
            'views' => 0, 'previousViews' => 0, 'visitors' => null, 'days' => [], 'top' => [], 'zone' => $zone,
        ];

        if ($chosen === null) {
            return $empty;
        }

        $today = $this->today();
        $state = DB::table('figures_sources')->where('plugin', $chosen)->first();
        $rows = DB::table('item_figures')
            ->whereNull('item_id')
            ->where('day', '>=', $today->subDays(13)->toDateString())
            ->get(['day', 'views', 'visitors'])
            ->keyBy(fn (object $row): string => (string) $row->day);

        $days = [];
        $views = 0;
        $visitors = null;

        for ($back = 6; $back >= 0; $back--) {
            $day = $today->subDays($back)->toDateString();
            $count = (int) ($rows[$day]->views ?? 0);
            $views += $count;

            if (isset($rows[$day]) && $rows[$day]->visitors !== null) {
                $visitors = ($visitors ?? 0) + (int) $rows[$day]->visitors;
            }

            $days[] = ['day' => $day, 'views' => $count, 'today' => $back === 0];
        }

        $previous = 0;

        for ($back = 7; $back <= 13; $back++) {
            $previous += (int) ($rows[$today->subDays($back)->toDateString()]->views ?? 0);
        }

        $failedAt = $state?->last_failed_at;
        $okAt = $state?->last_ok_at;
        // A success clears the failure, so one that stands is the latest.
        $failing = $failedAt !== null;

        return [
            'state' => $failing ? 'failing' : ($okAt === null ? 'new' : 'ok'),
            'source' => ['plugin' => $chosen, 'label' => $this->registry->find($chosen)?->manifest?->label() ?? $chosen],
            'freshness' => $state?->freshness,
            'asOf' => $state?->as_of === null ? null : CarbonImmutable::parse($state->as_of)->toIso8601String(),
            'failedAt' => $failedAt === null ? null : CarbonImmutable::parse($failedAt)->toIso8601String(),
            'lastOkAt' => $okAt === null ? null : CarbonImmutable::parse($okAt)->toIso8601String(),
            'views' => $views,
            'previousViews' => $previous,
            'visitors' => $visitors,
            'days' => $days,
            'top' => $this->top($today),
            'zone' => $zone,
        ];
    }

    /**
     * The five published items with the most views in the last seven days.
     *
     * @return list<array{id: string, title: string, views: int, url: string}>
     */
    private function top(CarbonImmutable $today): array
    {
        $rows = DB::table('item_figures')
            ->join('contents', 'contents.id', '=', 'item_figures.item_id')
            ->join('paths', fn ($join) => $join->on('paths.target_id', '=', 'contents.id')->where('paths.target_type', 'content')->where('paths.is_current', true))
            ->where('item_figures.day', '>=', $today->subDays(6)->toDateString())
            ->whereNull('contents.deleted_at')
            ->where('contents.status', 'published')
            ->groupBy('contents.id', 'contents.title', 'contents.type', 'paths.path')
            ->orderByRaw('sum(item_figures.views) desc')
            ->orderBy('contents.id')
            ->limit(5)
            ->get(['contents.id', 'contents.title', 'contents.type', 'paths.path', DB::raw('sum(item_figures.views) as views')]);

        return $rows->map(fn (object $row): array => [
            'id' => (string) $row->id,
            'title' => (string) $row->title,
            'views' => (int) $row->views,
            'url' => route('content.edit', ['content' => $row->id], false),
        ])->values()->all();
    }

    /**
     * Today on the site's clock, the last day of every span.
     */
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->settings->string('general', 'timezone'))->startOfDay();
    }
}
