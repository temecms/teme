<?php

/**
 * Asks the chosen figures provider for the last days' numbers and keeps them in item_figures (issue 609): the operator's scheduled run, or a person who holds plugins.manage pressing Try again. A failed ask leaves the figures as they were and records when it failed.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Operations;

use App\Domain\Cache\PageTags;
use App\Domain\Figures\FiguresFetched;
use App\Domain\Figures\FiguresSource;
use App\Domain\Figures\Operations\Input\SyncFiguresInput;
use App\Domain\Figures\Queries\FiguresItems;
use App\Domain\Plugins\Operations\Concerns\AuthorizesPluginChanges;
use App\Domain\Plugins\Seo\SeoPlugin;
use App\Domain\Plugins\Seo\SeoPlugins;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Figures\FiguresAnswer;
use Teme\Contracts\Figures\FiguresFreshness;
use Teme\Contracts\Figures\FiguresQuery;
use Teme\Contracts\Figures\HasFigures;
use Teme\Contracts\Figures\ItemFigures;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Settings\SettingsReader;
use Throwable;

final class SyncFigures extends BaseOperation
{
    use AuthorizesPluginChanges;

    /** The socket's name in a recorded fault. */
    public const string SOCKET = 'figures';

    /** Days asked for on an ordinary run. */
    public const int RECENT_DAYS = 2;

    /** Days asked for when a source is first chosen. */
    public const int BACKFILL_DAYS = 30;

    public function __construct(
        private readonly FiguresSource $source,
        private readonly FiguresItems $items,
        private readonly SeoPlugins $plugins,
        private readonly SettingsReader $settings,
    ) {}

    /**
     * Asked outside the transaction, so a slow provider never holds a lock.
     */
    protected function prepare(OperationInput $input): OperationInput
    {
        /** @var SyncFiguresInput $input */
        $plugin = $this->source->chosen();

        return $input->withFetched($plugin === null ? null : $this->fetch($plugin));
    }

    protected function validate(OperationInput $input): void
    {
        //
    }

    /**
     * @return array{plugin: string, rows: int, failed: bool}|null null when no source is chosen
     */
    protected function perform(OperationInput $input): ?array
    {
        /** @var SyncFiguresInput $input */
        $fetched = $input->fetched;

        if ($fetched === null) {
            return null;
        }

        $now = CarbonImmutable::now();
        $stamp = $now->toIso8601String();

        if ($fetched->failed) {
            DB::table('figures_sources')->upsert([['plugin' => $fetched->plugin, 'last_failed_at' => $stamp]], ['plugin'], ['last_failed_at']);

            return ['plugin' => $fetched->plugin, 'rows' => 0, 'failed' => true];
        }

        $rows = [];

        foreach ($this->dayRows($fetched->site) as $day => $row) {
            $rows[] = ['item_id' => null, 'day' => $day, ...$row, 'fetched_at' => $stamp];
        }

        foreach ($fetched->items as $id => $figures) {
            // Only items the sync asked about: an answer can't write rows for an ID it was never given.
            if (! in_array($id, $fetched->asked, true)) {
                continue;
            }

            foreach ($this->dayRows($figures) as $day => $row) {
                $rows[] = ['item_id' => $id, 'day' => $day, ...$row, 'fetched_at' => $stamp];
            }
        }

        // The site's rows have no item, so their uniqueness is a partial index, which upsert() can't name.
        foreach (array_filter($rows, fn (array $row): bool => $row['item_id'] === null) as $row) {
            DB::statement(
                'INSERT INTO item_figures (item_id, day, views, visitors, fetched_at) VALUES (NULL, ?, ?, ?, ?)
                 ON CONFLICT (day) WHERE item_id IS NULL DO UPDATE SET views = EXCLUDED.views, visitors = EXCLUDED.visitors, fetched_at = EXCLUDED.fetched_at',
                [$row['day'], $row['views'], $row['visitors'], $row['fetched_at']],
            );
        }

        foreach (array_chunk(array_filter($rows, fn (array $row): bool => $row['item_id'] !== null), 500) as $chunk) {
            DB::table('item_figures')->upsert($chunk, ['item_id', 'day'], ['views', 'visitors', 'fetched_at']);
        }

        DB::table('figures_sources')->upsert([[
            'plugin' => $fetched->plugin,
            'as_of' => $fetched->asOf ?? $stamp,
            'freshness' => $fetched->freshness->value,
            'last_ok_at' => $stamp,
            'last_failed_at' => null,
            'backfilled_to' => $fetched->to,
        ]], ['plugin'], ['as_of', 'freshness', 'last_ok_at', 'last_failed_at', 'backfilled_to']);

        // Lists drawn most read first go stale with the numbers; purged after commit, with the page cache's own rule.
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SETTINGS, 'figures', [PageTags::FIGURES]));

        return ['plugin' => $fetched->plugin, 'rows' => count($rows), 'failed' => false];
    }

    /**
     * Asks the provider for the site, then for the items in calls of at most 100. Any failure fails the whole ask and is recorded as a fault.
     */
    private function fetch(SeoPlugin $plugin): FiguresFetched
    {
        $zone = $this->settings->string('general', 'timezone');
        $today = CarbonImmutable::now($zone)->startOfDay();
        $first = DB::table('figures_sources')->where('plugin', $plugin->name)->value('backfilled_to') === null;
        $from = $today->subDays(($first ? self::BACKFILL_DAYS : self::RECENT_DAYS) - 1)->toDateString();
        $to = $today->toDateString();

        $running = $plugin->running;

        if (! $running instanceof HasFigures) {
            return new FiguresFetched($plugin->name, $from, $to, true);
        }

        $items = $this->items->forSync();
        $site = null;
        $byItem = [];
        $asOf = null;
        $freshness = FiguresFreshness::Minutes;

        try {
            $answer = $running->figures(new FiguresQuery([], $from, $to, true));
            $site = $answer->site;
            $asOf = $this->time($answer);
            $freshness = $answer->freshness;

            foreach (array_chunk($items, FiguresItems::PER_CALL) as $chunk) {
                $answered = $running->figures(new FiguresQuery($chunk, $from, $to, true));

                foreach ($answered->items as $id => $figures) {
                    $byItem[(string) $id] = $figures;
                }
            }
        } catch (Throwable $failure) {
            $this->plugins->fault($plugin, self::SOCKET, HasFigures::class, $failure);

            return new FiguresFetched($plugin->name, $from, $to, true);
        }

        return new FiguresFetched(
            $plugin->name,
            $from,
            $to,
            false,
            $site,
            $byItem,
            $asOf,
            $freshness,
            array_map(fn ($item): string => $item->item->id, $items),
        );
    }

    /**
     * The provider's as-of time if it is a real time, else null.
     */
    private function time(FiguresAnswer $answer): ?string
    {
        try {
            return CarbonImmutable::parse($answer->asOf)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * One row for each day the provider gave figures for.
     *
     * @return array<string, array{views: int, visitors: int|null}>
     */
    private function dayRows(?ItemFigures $figures): array
    {
        $rows = [];

        foreach ($figures->daily ?? [] as $day => $views) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $day) !== 1) {
                continue;
            }

            $visitors = $figures?->dailyVisitors[$day] ?? null;
            $rows[(string) $day] = ['views' => max(0, (int) $views), 'visitors' => $visitors === null ? null : max(0, (int) $visitors)];
        }

        return $rows;
    }
}
