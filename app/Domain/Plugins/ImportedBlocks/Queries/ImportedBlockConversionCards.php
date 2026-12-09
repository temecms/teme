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

use App\Domain\Plugins\ImportedBlocks\ImportedConverters;
use App\Domain\Plugins\ImportedBlocks\Models\ImportedBlockConversion;
use App\Domain\Plugins\PluginAccess;
use App\Models\User;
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
        $held = [];

        foreach (ImportedBlockHolders::counts() as $row) {
            $held[$row['kind']."\n".$row['name']] = $row['count'];
        }

        $canChange = $viewer->can(PluginAccess::MANAGE);
        $rows = [];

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
            $count = $held[$converter->kind."\n".$converter->name] ?? 0;

            if ($count === 0 && ($state === null || $state === 'finished')) {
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
     * The latest run for a block, as the person stops or carries it on.
     */
    public static function latest(string $plugin, string $kind, string $name): ?ImportedBlockConversion
    {
        return ImportedBlockConversion::query()->where('plugin', $plugin)->where('kind', $kind)->where('name', $name)->orderByDesc('id')->first();
    }
}
