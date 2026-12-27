<?php

/**
 * What the import report, the plugin screen and Tools > Jobs show of
 * imported blocks a running plugin can take over (issue 970): how many
 * articles' blocks wait, and how the latest run for them is going.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\ImportedBlocks\Queries;

use App\Domain\Plugins\ImportedBlocks\ImportedConverter;
use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use App\Domain\Plugins\ImportedBlocks\Models\ImportedBlockConversion;
use App\Domain\Plugins\PluginAccess;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class ImportedBlockConversionCards
{
    public function __construct(private ImportedConverters $converters) {}

    /**
     * One row for each block or shortcode a running plugin takes over that
     * the articles still hold, or whose run has not finished.
     *
     * @return list<array{plugin: string, pluginLabel: string, kind: string, name: string, count: int, run: array{id: string, state: string, done: int, total: int, failed: int}|null, canChange: bool}>
     */
    public function for(User $viewer): array
    {
        $canChange = $viewer->can(PluginAccess::MANAGE);
        $latest = [];

        foreach ($this->converters->all() as $converter) {
            $run = ImportedBlockConversion::query()
                ->where('plugin', $converter->code)->where('kind', $converter->kind)->where('name', $converter->name)
                ->orderByDesc('id')->first();
            $job = $run?->tracked_job_id === null ? null : DB::table('tracked_jobs')->where('id', $run->tracked_job_id)->value('state');

            $state = match (true) {
                $run === null => null,
                $run->state === 'finished' => 'finished',
                in_array($job, ['cancelled', 'failed'], true) || $run->state === 'stopped' => 'stopped',
                default => 'running',
            };
            $latest[] = [$converter, $run, $state];
        }

        // Counting reads every article, so only once a row needs its count (issue 1495).
        $held = null;
        $rows = [];

        foreach ($latest as [$converter, $run, $state]) {
            // A run that is going or stopped says itself how far it is.
            $counts = $state === null || $state === 'finished';
            $held = $counts ? $held ?? self::held($latest) : $held;
            $count = $counts ? $held[$converter->kind."\n".$converter->name] ?? 0 : max(0, (int) $run?->total - (int) $run?->done);

            if ($counts && $count === 0) {
                continue;
            }

            $rows[] = [
                'plugin' => $converter->code,
                'pluginLabel' => $converter->pluginLabel,
                'kind' => $converter->kind,
                'name' => $converter->name,
                'count' => $count,
                'run' => $run === null || $state === 'finished' ? null : ['id' => $run->id, 'state' => (string) $state, 'done' => $run->done, 'total' => $run->total, 'failed' => $run->failed],
                'canChange' => $canChange,
            ];
        }

        return $rows;
    }

    /**
     * How many blocks the articles hold, by kind and name. While a run is
     * going the screen asks every few seconds, so the answer is kept for a
     * minute, or until one of the runs finishes.
     *
     * @param  list<array{ImportedConverter, ?ImportedBlockConversion, ?string}>  $latest
     *
     * @return array<string, int>
     */
    private static function held(array $latest): array
    {
        if (! in_array('running', array_column($latest, 2), true)) {
            return self::count();
        }

        $runs = array_map(fn (array $one): string => $one[1]?->id.':'.$one[2], $latest);

        return Cache::remember('imported-blocks-held:'.hash('sha256', implode(',', $runs)), 60, fn (): array => self::count());
    }

    /**
     * @return array<string, int>
     */
    private static function count(): array
    {
        $held = [];

        foreach (ImportedBlockHolders::counts() as $row) {
            $held[$row['kind']."\n".$row['name']] = $row['count'];
        }

        return $held;
    }

    /**
     * The latest run for a block, as the person stops or carries it on.
     */
    public static function latest(string $plugin, string $kind, string $name): ?ImportedBlockConversion
    {
        return ImportedBlockConversion::query()->where('plugin', $plugin)->where('kind', $kind)->where('name', $name)->orderByDesc('id')->first();
    }
}
