<?php

/**
 * The jobs that run on a schedule, one line each (issue 2009): every schedule
 * the enabled plugins declare, how often it runs, when it is next due or why
 * it isn't, and its last runs. It writes nothing.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Queries;

use App\Domain\Jobs\Queries\TrackedJobList;
use App\Domain\Plugins\Consent;
use App\Domain\Plugins\Jobs\DeclaredJobs;
use App\Domain\Plugins\Jobs\DueSchedules;
use App\Domain\Plugins\Jobs\ScheduleRunner;
use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRegistry;

/**
 * @phpstan-import-type JobRow from TrackedJobList
 *
 * @phpstan-type ScheduledJob array{id: string, label: string, plugin: string, every: string, next: string|null, stopped: string|null, runs: list<JobRow>}
 */
final readonly class ScheduledJobs
{
    /** The runs shown of each. */
    public const int RUNS = 5;

    public function __construct(
        private PluginRegistry $registry,
        private DueSchedules $due,
        private ScheduleRunner $runner,
        private TrackedJobList $jobs,
    ) {}

    /**
     * Returns how many schedules the enabled plugins declare.
     */
    public function count(): int
    {
        return count($this->declared());
    }

    /**
     * Returns each schedule with its last runs: those whose last run failed
     * first, then by the plugin's name.
     *
     * @return list<ScheduledJob>
     */
    public function all(): array
    {
        $declared = $this->declared();
        $runs = $this->jobs->ofSchedules(array_map(fn (array $one): array => [(string) $one['record']->code, $one['schedule']['job']], $declared), self::RUNS);
        $rows = [];

        foreach ($declared as ['record' => $record, 'schedule' => $schedule, 'label' => $label, 'plugin' => $plugin, 'problem' => $problem]) {
            $id = $record->code.':'.$schedule['job'];
            $stopped = $problem ?? $this->due->whyNotDue($record, $schedule);

            $rows[] = [
                'id' => $id,
                'label' => $label,
                'plugin' => $plugin,
                'every' => self::words($this->due->interval($record, $schedule)),
                'next' => $stopped === null ? $this->due->nextDue($record, $schedule['job'])?->utc()->toIso8601String() : null,
                'stopped' => $stopped,
                'runs' => $runs[$id] ?? [],
            ];
        }

        usort($rows, fn (array $a, array $b): int => [($a['runs'][0]['state'] ?? '') !== 'failed', mb_strtolower($a['plugin']), mb_strtolower($a['label'])] <=> [($b['runs'][0]['state'] ?? '') !== 'failed', mb_strtolower($b['plugin']), mb_strtolower($b['label'])]);

        return $rows;
    }

    /**
     * How often a schedule runs, in words. It is counted from the last run,
     * so no time of day is said.
     */
    private static function words(string $every): string
    {
        return match ($every) {
            'minute' => __('Every minute'),
            'five-minutes' => __('Every 5 minutes'),
            'fifteen-minutes' => __('Every 15 minutes'),
            'hour' => __('Every hour'),
            'two-hours' => __('Every 2 hours'),
            'three-hours' => __('Every 3 hours'),
            'six-hours' => __('Every 6 hours'),
            'twelve-hours' => __('Every 12 hours'),
            'day' => __('Every day'),
            'week' => __('Every week'),
            default => $every,
        };
    }

    /**
     * The enabled plugins' schedules, each with its job's name in the admin's
     * language and why none of its plugin's can run, if so.
     *
     * @return list<array{record: PluginRecord, schedule: array{job: string, every: string, enabledBy?: string, everyFrom?: string}, label: string, plugin: string, problem: string|null}>
     */
    private function declared(): array
    {
        $all = [];
        $locale = app()->getLocale();

        foreach (PluginRecord::query()->where('state', PluginRecord::ENABLED)->orderBy('name')->get() as $record) {
            $manifest = $this->registry->find($record->name)?->manifest;

            if ($manifest === null) {
                continue;
            }

            $jobs = DeclaredJobs::of($manifest);
            $problem = $this->runner->problem($record) ?? (Consent::covers($record->consent, $manifest) ? null : __('Waiting for its new permissions to be agreed.'));

            foreach ($jobs->schedules() as $schedule) {
                $all[] = [
                    'record' => $record,
                    'schedule' => $schedule,
                    'label' => ManifestText::for((string) $record->code)->text($jobs->job($schedule['job'])['label'] ?? $schedule['job'], $locale),
                    'plugin' => $manifest->label(),
                    'problem' => $problem,
                ];
            }
        }

        return $all;
    }
}
