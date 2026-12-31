<?php

/**
 * What Tools › Import draws (I-227): the sites Teme imports from, where each stands, a run with its steps and counts, and, for a report, a run's objects by kind and outcome, its messages and its two files. It writes nothing.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Queries;

use App\Domain\Import\File\FileNotes;
use App\Domain\Import\ImportMessageLevel;
use App\Domain\Import\ImportOutcome;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportFile;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Import\Operations\RecordPluginOptions;
use App\Domain\Import\OtherStatuses;
use App\Domain\Import\Phases\ImportPhase;
use App\Domain\Import\Phases\ImportPhases;
use App\Domain\Import\Phases\Settings\SiteSettingsStep;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\PluginData\PluginDataLists;
use App\Domain\Import\PluginData\PluginDataReport;
use App\Domain\Import\Source\SourceReaders;
use App\Domain\Import\Tracking\ImportRunJobs;
use App\Domain\Import\Tracking\PhaseLog;
use App\Domain\Plugins\Readers\ImportReaders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class ImportScreen
{
    /** A site's state, with the words people read. */
    public const array STATES = ['none' => 'Connected', 'running' => 'Importing', 'stopped' => 'Stopped', 'finished' => 'Imported'];

    /**
     * The kinds of object a report names, in its order, with their labels
     * (I-345): pairs, never keyed by a type's name.
     */
    public const array TYPES = [
        ['user', 'People'],
        ['term', 'Categories and tags'],
        ['attachment', 'Media files'],
        ['outside-image', 'Images from other sites'],
        ['post', 'Posts and pages'],
        ['comment', 'Comments'],
        ['menu', 'Menus'],
        ['menu-item', 'Menu items'],
        ['redirect', 'Redirects'],
        ['setting', 'Settings'],
        ['file', 'File addresses'],
    ];

    /** How many message codes a report lists; the full report has every one. */
    private const int CODES = 50;

    /** How many objects one statement of a file reads. */
    private const int BATCH = 500;

    /** The map's object type of posts and pages, whose outside pictures a picture pass swaps (#716). */
    private const string POSTS = 'post';

    public function __construct(private ImportRuns $runs, private ImportPhases $phases, private ImportRunJobs $tracking) {}

    /**
     * The label of the import reader behind each site an import reader's file
     * made, by site ID; a site from WordPress has no entry. A reader no longer
     * on the site is named by its key.
     *
     * @return array<string, string>
     */
    public function readerLabels(ImportReaders $readers): array
    {
        $labels = [];

        foreach (ImportSource::query()->where('kind', '!=', 'wordpress')->get() as $source) {
            $labels[(string) $source->id] = $readers->find((string) $source->kind)->label ?? (string) $source->kind;
        }

        return $labels;
    }

    /**
     * Returns the sites Teme knows, newest first: each with where it stands, the Teme Companion version it last reported, whether its password is forgotten, its latest import's start and the address of its page.
     *
     * @return list<array{id: string, address: string, host: string, state: string, stateLabel: string, pluginVersion: string, forgotten: bool, lastImportAt: string|null, href: string, kind: 'companion'|'file', uploadedAt: string|null}>
     */
    public function sites(): array
    {
        $sites = [];
        $readers = app(SourceReaders::class);

        foreach (ImportSource::query()->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get() as $source) {
            $latest = $this->runs->latest((string) $source->id);
            $pass = $latest === null ? null : $this->runs->passOf((string) $latest->id);
            $passActive = $pass !== null && $pass->state !== ImportRunState::Finished;
            $state = $passActive ? $pass->state->value : ($latest === null ? 'none' : $latest->state->value);
            // The file it reads from now: none once it is connected live after the upload (issue 1570).
            $export = $readers->fileOf($source);

            $sites[] = [
                'id' => (string) $source->id,
                'address' => $source->address,
                'host' => self::host($source->address),
                'state' => $state,
                'stateLabel' => $passActive ? ($state === 'running' ? __('Pictures running') : __('Pictures stopped')) : __(self::STATES[$state]),
                'pluginVersion' => $source->plugin_version,
                'forgotten' => $source->forgotten_at !== null,
                'lastImportAt' => $latest?->started_at->utc()->toIso8601String(),
                'href' => route('tools.importer.show', ['source' => (string) $source->id], false),
                'kind' => $export === null ? 'companion' : 'file',
                'uploadedAt' => $export?->created_at->utc()->toIso8601String(),
            ];
        }

        return $sites;
    }

    /**
     * Returns one site as its page draws it: its address, who it is connected as, when it was last probed and whether its password is forgotten, and the export file it reads from now, if any; null when Teme has no such site. A site never connected live has no user name, version or connection date.
     *
     * @return array{id: string, address: string, host: string, userName: string|null, pluginVersion: string|null, connectedAt: string|null, forgotten: bool, connected: bool, file: array{id: string, name: string, sizeBytes: int, madeAt: string|null, uploadedAt: string, deletesOn: string|null}|null, otherHosts: list<string>, suggestedHosts: list<array{host: string, links: int}>}|null
     */
    public function site(string $sourceId): ?array
    {
        $source = ImportSource::query()->find($sourceId);

        if ($source === null) {
            return null;
        }

        return [
            'id' => (string) $source->id,
            'address' => $source->address,
            'host' => self::host($source->address),
            'userName' => $source->user_name,
            'pluginVersion' => $source->plugin_version,
            'connectedAt' => $source->probed_at?->utc()->toIso8601String(),
            'forgotten' => $source->forgotten_at !== null,
            'connected' => $source->api_root !== null,
            'file' => $this->file($source),
            'otherHosts' => array_values(array_filter((array) ($source->other_hosts ?? []), is_string(...))),
            'suggestedHosts' => $source->forgotten_at !== null || $source->credential === null
                ? []
                : app(SuggestedHosts::class)->for($source),
        ];
    }

    /**
     * Returns the step a site's page opens at (I-227): Connect while its
     * password is forgotten and nothing runs; Analyze and Choose before its
     * first import, before an import of a newer export file, and once a site
     * is connected live after its last import, from a file; Import
     * while its latest import runs or has stopped; Report once that has
     * finished. A site never connected live with no file left is at
     * Connect. Null when Teme has no such site.
     */
    public function step(string $sourceId): ?string
    {
        $source = ImportSource::query()->find($sourceId);

        if ($source === null) {
            return null;
        }

        $latest = $this->runs->latest($sourceId);
        $file = app(SourceReaders::class)->fileOf($source);
        // A file read after the latest import began waits for its own.
        $newerFile = $file !== null && $latest !== null && $latest->state !== ImportRunState::Running && $file->id !== $latest->file_id && $file->created_at->greaterThan($latest->started_at);
        // Connected live since its last import came from a file: the live site waits for its own import (issue 1351).
        $nowLive = $file === null && $source->api_root !== null && $latest !== null && $latest->state !== ImportRunState::Running && $latest->file_id !== null && $source->probed_at?->greaterThan($latest->started_at) === true;

        return match (true) {
            $source->forgotten_at !== null && $latest?->state !== ImportRunState::Running => 'connect',
            $source->api_root === null && $file === null && $latest === null => 'connect',
            $latest === null, $newerFile, $nowLive => 'plan',
            $latest->state === ImportRunState::Finished => 'report',
            default => 'import',
        };
    }

    /**
     * Returns whether a finished import's site can be planned again, to
     * change what comes across or bring more of its categories (issues 1325,
     * 1853): its latest import has finished, and Teme can still read it,
     * live or from its file.
     */
    public function plansAgain(string $sourceId): bool
    {
        $source = ImportSource::query()->find($sourceId);

        return $source !== null
            && $source->forgotten_at === null
            && $this->runs->latest($sourceId)?->state === ImportRunState::Finished
            && ($source->api_root !== null || app(SourceReaders::class)->fileOf($source) !== null);
    }

    /**
     * Returns the ID of the site's latest import, or null when it has had none.
     */
    public function latestRun(string $sourceId): ?string
    {
        $latest = $this->runs->latest($sourceId);

        return $latest === null ? null : (string) $latest->id;
    }

    /**
     * Returns one import as its page draws it: its kind and state, when it started and ended, why it stopped, its counts and its steps; null when Teme has no such import.
     *
     * An import that brought the articles first also has its picture pass:
     * how it stands, the files it brought, the posts still showing pictures
     * from the old site, and whether a pass may start again (#716).
     *
     * @return array{id: string, kind: string, kindLabel: string, state: string, stateLabel: string, startedAt: string, endedAt: string|null, stopMessage: string|null, counts: array{created: int, updated: int, skipped: int, failed: int, warnings: int}, steps: list<array{key: string, label: string, state: string}>, file: array{id: string, name: string, sizeBytes: int, uploadedAt: string, deletesOn: string|null, deleted: bool}|null, picturePass: array{id: string|null, state: string|null, stateLabel: string|null, href: string|null, files: int, total: int|null, waiting: int, again: bool}|null}|null
     */
    public function run(string $runId): ?array
    {
        $run = ImportRun::query()->find($runId);

        if ($run === null) {
            return null;
        }

        return [
            'id' => (string) $run->id,
            'kind' => $run->kind->value,
            'kindLabel' => $run->kind->label(),
            'state' => $run->state->value,
            'stateLabel' => $run->state->label(),
            'startedAt' => $run->started_at->utc()->toIso8601String(),
            'endedAt' => $run->ended_at?->utc()->toIso8601String(),
            'stopMessage' => $run->stop_message,
            'counts' => $this->counts($run),
            'steps' => $this->steps($run),
            'file' => $this->runFile($run),
            'picturePass' => $this->picturePass($run),
        ];
    }

    /**
     * The report's lines for an import of chosen categories (issue 1325):
     * the posts in none of them, and, once the pictures have come, the media
     * files not copied; none for an import of every category.
     *
     * @return list<array{key: string, label: string, count: int|null}>
     */
    private function postsLeft(ImportRun $run): array
    {
        if (LeftBehind::of($run->choices)->categories() === null) {
            return [];
        }

        $source = (string) $run->source_id;
        $rows = [['key' => 'post-categories', 'label' => __('Posts in categories you didn’t choose'), 'count' => app(ChosenPosts::class)->left($source)]];
        $media = $run->choices['media_total'] ?? null;

        if (is_int($media) && $this->runs->passOf((string) $run->id)?->state === ImportRunState::Finished) {
            $here = DB::table('import_map')->where('source_id', $source)->where('object_type', 'attachment')->whereNotNull('teme_id')->count();
            $rows[] = ['key' => 'post-pictures', 'label' => __('Pictures only those posts use'), 'count' => max(0, $media - $here)];
        }

        return $rows;
    }

    /**
     * The picture pass that follows an import that brought the articles
     * first, as its page shows it under the import; null for any other run.
     *
     * @return array{id: string|null, state: string|null, stateLabel: string|null, href: string|null, files: int, total: int|null, waiting: int, again: bool}|null
     */
    private function picturePass(ImportRun $run): ?array
    {
        if ($run->kind === ImportRunKind::MediaPass || ($run->choices['media'] ?? null) !== 'later') {
            return null;
        }

        $pass = $this->runs->passOf((string) $run->id);
        $waiting = DB::table('import_map')
            ->where('source_id', $run->source_id)->where('object_type', self::POSTS)->whereNotNull('teme_id')
            ->whereRaw("(facts -> 'waiting_media') <> '[]'::jsonb")
            ->count();
        $again = $run->state === ImportRunState::Finished && $waiting > 0 && $this->runs->running((string) $run->source_id) === null
            && ($run->file_id === null || ImportFile::query()->whereKey($run->file_id)->where('state', 'ready')->whereNull('deleted_at')->exists());
        $analysis = $run->file_id === null ? app(ImportAnalysis::class)->kept((string) $run->source_id)?->toArray() : null;
        $media = $analysis === null ? null : collect($analysis['comes'])->firstWhere('key', 'media');
        $total = $run->file_id === null ? ($media['count'] ?? null) : app(ImportFiles::class)->counts((string) $run->file_id)['mediaCount'];
        // With chosen categories, how many pictures they use is known only once they have come (issue 1325).
        $total = LeftBehind::of($run->choices)->categories() === null ? $total : null;
        $files = $pass === null ? 0 : DB::table('import_map')->where('run_id', $pass->id)
            ->where('object_type', 'attachment')
            ->whereIn('outcome', [ImportOutcome::Created->value, ImportOutcome::Updated->value])
            ->count();

        return [
            'id' => $pass === null ? null : (string) $pass->id,
            'state' => $pass?->state->value,
            'stateLabel' => $pass?->state->label(),
            'href' => $pass === null ? null : route('tools.importer.show', ['source' => (string) $run->source_id, 'run' => (string) $pass->id], false),
            'files' => $files,
            'total' => $total,
            'waiting' => $waiting,
            'again' => $again,
        ];
    }

    /**
     * Returns the timeline of the import a run belongs to (issue 988): the four figures over the whole import, then a block for each run, the picture pass first when there is one, each with its steps, their durations and, for the running step, how far it has got and the time left; and the table of both runs with a file for each and for the whole. Null when Teme has no such run.
     *
     * @return array{figures: array{imported: int, warnings: int, failed: int, left: array{state: string, seconds: int|null}}, blocks: list<array{id: string, title: string, runLabel: string, state: string, stateLabel: string, seconds: int, stopMessage: string|null, waiting: int|null, steps: list<array{key: string, label: string, state: string, seconds: int|null, done: int|null, total: int|null, secondsLeft: int|null, estimating: bool}>}>, whole: array{runs: list<array{id: string, label: string, state: string, stateLabel: string, counts: array{created: int, updated: int, skipped: int, failed: int, warnings: int}, href: string}>, everything: string, attention: string}}|null
     */
    public function timeline(string $runId): ?array
    {
        $run = ImportRun::query()->find($runId);

        if ($run === null) {
            return null;
        }

        $anchor = $run->kind === ImportRunKind::MediaPass && $run->follows_run_id !== null ? (ImportRun::query()->find($run->follows_run_id) ?? $run) : $run;
        $pass = $anchor->kind === ImportRunKind::MediaPass ? null : $this->runs->passOf((string) $anchor->id);
        $ordered = array_values(array_filter([$pass, $anchor]));
        $now = CarbonImmutable::now();
        $waiting = $pass === null ? null : ($this->picturePass($anchor)['waiting'] ?? null);

        $blocks = [];
        $rows = [];
        $figures = ['imported' => 0, 'warnings' => 0, 'failed' => 0];
        $left = ['state' => 'none', 'seconds' => null];

        foreach ($ordered as $each) {
            $counts = $this->counts($each);
            $figures['imported'] += $counts['created'] + $counts['updated'];
            $figures['warnings'] += $counts['warnings'];
            $figures['failed'] += $counts['failed'];

            $steps = $this->timelineSteps($each, $now);
            $at = collect($steps)->firstWhere('state', 'now');

            if ($each->state === ImportRunState::Running && $at !== null) {
                $left = ['state' => $at['secondsLeft'] === null ? 'working-out' : 'time', 'seconds' => $at['secondsLeft']];
            }

            $label = self::runLabel($each);
            $blocks[] = [
                'id' => (string) $each->id,
                'title' => match (true) {
                    $each->kind === ImportRunKind::MediaPass => 'Pictures',
                    ($each->choices['media'] ?? null) === 'later' => 'Articles',
                    default => $each->kind->label(),
                },
                'runLabel' => $label,
                'state' => $each->state->value,
                'stateLabel' => $each->state->label(),
                'seconds' => max(0, ($each->ended_at ?? $now)->getTimestamp() - $each->started_at->getTimestamp()),
                'stopMessage' => $each->stop_message,
                'waiting' => $each->kind === ImportRunKind::MediaPass ? $waiting : null,
                'steps' => $steps,
            ];
            $rows[] = [
                'id' => (string) $each->id,
                'label' => $label,
                'state' => $each->state->value,
                'stateLabel' => $each->state->label(),
                'counts' => $counts,
                'href' => route('tools.importer.download', ['run' => (string) $each->id, 'file' => 'everything'], false),
            ];
        }

        return [
            'figures' => [...$figures, 'left' => $left],
            'blocks' => $blocks,
            'whole' => [
                'runs' => $rows,
                'everything' => route('tools.importer.download', ['run' => (string) $anchor->id, 'file' => 'whole'], false),
                'attention' => route('tools.importer.download', ['run' => (string) $anchor->id, 'file' => 'whole-attention'], false),
            ],
        ];
    }

    /**
     * A run's steps for the timeline: each with what its phase log says of it.
     *
     * @return list<array{key: string, label: string, state: string, seconds: int|null, done: int|null, total: int|null, secondsLeft: int|null, estimating: bool}>
     */
    private function timelineSteps(ImportRun $run, CarbonImmutable $now): array
    {
        $log = PhaseLog::entries($run->phase_log);
        $rows = [];

        foreach ($this->steps($run) as $step) {
            $entries = array_values(array_filter($log, fn (array $entry): bool => $entry['phase'] === $step['key']));
            $state = $step['state'] === 'now' && $run->state !== ImportRunState::Running ? 'stopped' : $step['state'];
            $open = $state === 'now' ? ($entries === [] ? null : $entries[array_key_last($entries)]) : null;
            $seconds = $entries === [] ? null : array_sum(array_map(fn (array $entry): int => PhaseLog::seconds($entry, $now), $entries));
            $left = $open === null ? null : PhaseLog::secondsLeft($open, $now);

            $rows[] = [
                'key' => $step['key'],
                'label' => $step['label'],
                'state' => $state,
                'seconds' => $state === 'next' ? null : $seconds,
                'done' => $open === null || $open['total'] === null ? null : $open['done'],
                'total' => $open['total'] ?? null,
                'secondsLeft' => $left,
                'estimating' => $open !== null && $open['total'] !== null && $left === null,
            ];
        }

        return $rows;
    }

    /**
     * Returns the ID of the site a run belongs to, or null when Teme has no such run.
     */
    public function sourceOf(string $runId): ?string
    {
        $source = ImportRun::query()->whereKey($runId)->value('source_id');

        return $source === null ? null : (string) $source;
    }

    /**
     * Returns the choices and options of the site's last finished import, which a catch-up runs with, or null when none has finished.
     *
     * @return array{choices: array<string, mixed>, options: array<string, mixed>}|null
     */
    public function catchUpWith(string $sourceId): ?array
    {
        $run = $this->runs->lastFinished($sourceId);

        return $run === null ? null : ['choices' => $run->choices, 'options' => $run->options];
    }

    /**
     * Returns the site's imports, newest first and at most 20: each with its kind, state, start and end, its created and failed counts and the address of its report.
     *
     * @return list<array{id: string, kind: string, kindLabel: string, state: string, stateLabel: string, startedAt: string, endedAt: string|null, counts: array{created: int, failed: int}, href: string}>
     */
    public function runs(string $sourceId): array
    {
        $rows = [];

        foreach (ImportRun::query()->where('source_id', $sourceId)->orderByDesc('started_at')->orderByDesc('id')->limit(20)->get() as $run) {
            $counts = $this->counts($run);

            $rows[] = [
                'id' => (string) $run->id,
                'kind' => $run->kind->value,
                'kindLabel' => $run->kind->label(),
                'state' => $run->state->value,
                'stateLabel' => $run->state->label(),
                'startedAt' => $run->started_at->utc()->toIso8601String(),
                'endedAt' => $run->ended_at?->utc()->toIso8601String(),
                'counts' => ['created' => $counts['created'], 'failed' => $counts['failed']],
                'href' => route('tools.importer.show', ['source' => $sourceId, 'run' => (string) $run->id], false),
            ];
        }

        return $rows;
    }

    /**
     * Returns an import's report: its objects by kind and outcome, its messages grouped by code (errors first) with a plain group name and sentence, whether more codes exist than are listed, how many errors need attention, and whether it is ready to switch (null until it has finished and the address check exists). Null when Teme has no such import.
     *
     * @return array{types: list<array{type: string, label: string, created: int, updated: int, skipped: int, failed: int, warnings: int|null}>, leftBehind: list<array{key: string, label: string, count: int|null}>, moreCategories: bool, plansAgain: bool, drafts: list<array{status: string, name: string, count: int}>, notImported: list<array{key: string, title: string, line: string}>, messages: list<array{code: string, level: string, levelLabel: string, words: string, count: int, group: string, sentence: string|null}>, more: bool, levels: array{error: int, warning: int}, problems: int, ready: bool|null}|null
     */
    public function report(string $runId): ?array
    {
        $run = ImportRun::query()->find($runId);

        if ($run === null) {
            return null;
        }

        $counted = [];

        foreach (DB::table('import_map')->where('run_id', $runId)->selectRaw('object_type, outcome, count(*) AS total')->groupBy('object_type', 'outcome')->get() as $row) {
            $counted[(string) $row->object_type][(string) $row->outcome] = (int) $row->total;
        }

        // Each plugin's records get a row of their own (docs/proposals/plugin-import-socket.md).
        // A plugin's settings, when its importer reports them, count in its row too (issue 463).
        $plugins = isset($counted[PluginDataLists::TYPE]) || isset($counted[RecordPluginOptions::TYPE]) ? app(PluginDataReport::class)->rows($runId) : [];
        unset($counted[PluginDataLists::TYPE], $counted[RecordPluginOptions::TYPE]);
        $warned = self::warnedByType($runId);
        $types = [];
        $known = [];

        foreach (self::TYPES as [$type, $label]) {
            $known[] = $type;

            if (isset($counted[$type])) {
                $types[] = self::typeRow($type, __($label), $counted[$type], $warned[$type] ?? 0);
            }
        }

        $others = array_diff(array_keys($counted), $known);
        sort($others);

        foreach ($others as $type) {
            $types[] = self::typeRow((string) $type, (string) $type, $counted[$type], $warned[$type] ?? 0);
        }

        // A plugin's records are counted under one type for every plugin, so their warnings can't be told apart.
        foreach ($plugins as $plugin) {
            $types[] = [...$plugin, 'warnings' => null];
        }

        // Posts and pages that came across as drafts in this run for a status Teme lacks, by that status (issue 967).
        // Counted from the run's own notes: an item the run left alone as changed here has none, so it isn't counted again.
        // Named as the site labels the status, when the plan read its labels; else from the status itself.
        $labels = is_array($run->choices['status_labels'] ?? null) ? $run->choices['status_labels'] : [];
        $drafts = [];

        foreach (DB::table('import_messages')->where('run_id', $runId)->where('code', 'post.other-status-draft')->selectRaw("context->>'status' AS status, count(*) AS total")->groupByRaw("context->>'status'")->orderByRaw("count(*) DESC, context->>'status'")->get() as $row) {
            $drafts[] = ['status' => (string) $row->status, 'name' => is_string($labels[(string) $row->status] ?? null) ? $labels[(string) $row->status] : OtherStatuses::name((string) $row->status), 'count' => (int) $row->total];
        }

        $levels = DB::table('import_messages')->where('run_id', $runId)->selectRaw('level, count(*) AS total')->groupBy('level')->pluck('total', 'level');

        $codes = DB::table('import_messages')
            ->where('run_id', $runId)
            ->selectRaw('level, code, count(*) AS total, (array_agg(message ORDER BY created_at, id))[1] AS words')
            ->groupBy('level', 'code')
            // An empty front page first: it is the home page readers meet.
            ->orderByRaw("(code = ?) DESC, (level = 'error') DESC, count(*) DESC, code", [SiteSettingsStep::FRONT_EMPTY])
            ->limit(self::CODES + 1)
            ->get();

        // Fold codes that share a plain name (and every error into Failed), summing counts.
        $grouped = [];

        foreach ($codes->take(self::CODES) as $row) {
            $named = ImportMessageGroups::for((string) $row->code);
            $error = $row->level === ImportMessageLevel::Error->value;
            $group = $error ? __('Failed') : $named['group'];
            $sentence = $error
                ? __('These items failed and need attention.')
                : $named['sentence'];

            if (isset($grouped[$group])) {
                $grouped[$group]['count'] += (int) $row->total;

                continue;
            }

            $grouped[$group] = [
                'code' => (string) $row->code,
                'level' => (string) $row->level,
                'levelLabel' => $error ? 'Error' : 'Warning',
                'words' => (string) $row->words,
                'count' => (int) $row->total,
                'group' => $group,
                'sentence' => $sentence,
            ];
        }

        $messages = array_values($grouped);

        // A reader's file holds what Teme doesn't bring: each note is a warning of the run, as a WordPress import's warnings are.
        $fileReport = $run->file_id === null ? null : ImportFile::query()->whereKey($run->file_id)->first(['report'])?->report;
        $notes = FileNotes::rows(is_array($fileReport['notes'] ?? null) ? $fileReport['notes'] : []);
        $noteWarnings = 0;

        foreach ($notes as $note) {
            $messages[] = [
                'code' => 'reader.'.$note['kind'],
                'level' => ImportMessageLevel::Warning->value,
                'levelLabel' => 'Warning',
                'words' => $note['examples'] === [] ? $note['sentence'] : $note['sentence'].' '.__('For example: :ids.', ['ids' => implode(', ', $note['examples'])]),
                'count' => $note['count'],
                'group' => $note['group'],
                'sentence' => $note['sentence'],
            ];
            $noteWarnings += $note['count'];
        }

        $problems = DB::table('import_messages')->where('run_id', $runId)->where('level', ImportMessageLevel::Error->value)->count();
        $check = $this->phases->find('check');
        $again = $this->plansAgain((string) $run->source_id);

        return [
            'types' => $types,
            'pictures' => self::pictures($runId),
            'leftOut' => app(ImportUploadCopies::class)->forSource($run->source_id)['leftOut'] ?? null,
            'leftBehind' => [...LeftBehind::of($run->choices)->report(), ...$this->postsLeft($run)],
            'moreCategories' => LeftBehind::of($run->choices)->categories() !== null && $again,
            'plansAgain' => $again,
            'drafts' => $drafts,
            'notImported' => LeftBehind::notImported($run->choices),
            'messages' => $messages,
            'more' => $codes->count() > self::CODES,
            'levels' => ['error' => (int) ($levels[ImportMessageLevel::Error->value] ?? 0), 'warning' => (int) ($levels[ImportMessageLevel::Warning->value] ?? 0) + $noteWarnings],
            'problems' => $problems,
            'ready' => $run->state === ImportRunState::Finished && $check !== null && $check->runsIn($run->kind) ? $problems === 0 : null,
        ];
    }

    /**
     * The pictures this run brought, by where their files came from: the site's uploads copy, or the old site.
     *
     * @return array{copy: int, site: int}
     */
    private static function pictures(string $runId): array
    {
        $pictures = ['copy' => 0, 'site' => 0];

        foreach (DB::table('import_map')->where('run_id', $runId)->whereRaw("facts->>'picture_from' IN ('copy', 'site')")->groupByRaw("facts->>'picture_from'")->selectRaw("facts->>'picture_from' AS picture_from, count(*) AS total")->get() as $row) {
            $pictures[(string) $row->picture_from] = (int) $row->total;
        }

        return $pictures;
    }

    /**
     * Yields a report file's lines, each ending in a newline: the header, a line for each object of the run (only those that failed or have a message when $attentionOnly), then each message of the run's own.
     *
     * @return iterable<string>
     */
    public function lines(string $runId, bool $attentionOnly): iterable
    {
        yield "type,wordpress_id,outcome,teme_type,teme_id,messages\n";

        yield from $this->rowsOf([$runId => null], $attentionOnly);
    }

    /**
     * Yields the whole import's file: the same lines with a last column, the run each came from, for the articles' run and the picture pass after it (issue 988).
     *
     * @return iterable<string>
     */
    public function wholeLines(string $sourceId, bool $attentionOnly, ?string $runId = null): iterable
    {
        yield "type,wordpress_id,outcome,teme_type,teme_id,messages,run\n";

        yield from $this->rowsOf($this->wholeImport($sourceId, $runId)['labels'] ?? [], $attentionOnly);
    }

    /**
     * The site's latest full import (or the one a run belongs to) and the picture pass that follows it, which together are its whole import; their rows are the map's own, where each object keeps the outcome of the last run to touch it, so both runs' rows merge by kind and ID with the latest outcome.
     *
     * @return array{runs: list<string>, labels: array<string, string>}|null
     */
    public function wholeImport(string $sourceId, ?string $runId = null): ?array
    {
        $latest = $runId === null ? $this->runs->latest($sourceId) : ImportRun::query()->where('source_id', $sourceId)->find($runId);

        if ($latest !== null && $latest->kind === ImportRunKind::MediaPass && $latest->follows_run_id !== null) {
            $latest = ImportRun::query()->find($latest->follows_run_id);
        }

        if ($latest === null) {
            return null;
        }

        $pass = $this->runs->passOf((string) $latest->id);
        $labels = [(string) $latest->id => self::runLabel($latest)];

        if ($pass !== null) {
            $labels[(string) $pass->id] = self::runLabel($pass);
        }

        return ['runs' => array_keys($labels), 'labels' => $labels];
    }

    /**
     * What a run's own file is called: "Articles run" for an import that left its pictures for a pass, "Pictures run" for the pass.
     */
    private static function runLabel(ImportRun $run): string
    {
        return match (true) {
            $run->kind === ImportRunKind::MediaPass => 'Pictures run',
            ($run->choices['media'] ?? null) === 'later' => 'Articles run',
            default => 'Import run',
        };
    }

    /**
     * The lines of the objects and run messages of the given runs, each run's label in a last column when labels are given.
     *
     * @param  array<string, string|null>  $runs  run ID => label, or null for no last column
     *
     * @return iterable<string>
     */
    private function rowsOf(array $runs, bool $attentionOnly): iterable
    {
        $ids = array_map(strval(...), array_keys($runs));
        $after = '';

        while (true) {
            $batch = DB::table('import_map')
                ->whereIn('run_id', $ids)
                ->where('id', '>', $after)
                ->when($attentionOnly, fn ($query) => $query->where(fn ($either) => $either
                    ->where('outcome', ImportOutcome::Failed->value)
                    ->orWhereExists(fn ($messages) => $messages->selectRaw('1')->from('import_messages')->whereColumn('import_messages.map_id', 'import_map.id'))))
                ->orderBy('id')
                ->limit(self::BATCH)
                ->get();

            if ($batch->isEmpty()) {
                break;
            }

            $words = [];

            foreach (DB::table('import_messages')->whereIn('map_id', $batch->pluck('id'))->orderBy('created_at')->orderBy('id')->get(['map_id', 'message']) as $message) {
                $words[(string) $message->map_id][] = (string) $message->message;
            }

            foreach ($batch as $row) {
                $cells = [
                    (string) $row->object_type,
                    (string) $row->object_id,
                    (string) $row->outcome,
                    (string) $row->teme_type,
                    (string) $row->teme_id,
                    implode(' | ', $words[(string) $row->id] ?? []),
                ];
                $label = $runs[(string) $row->run_id] ?? null;

                if ($label !== null) {
                    $cells[] = $label;
                }

                yield implode(',', array_map(self::cell(...), $cells))."\n";
            }

            $after = (string) $batch->last()->id;
        }

        foreach (DB::table('import_messages')->whereIn('run_id', $ids)->whereNull('map_id')->orderBy('created_at')->orderBy('id')->get(['run_id', 'message']) as $message) {
            $label = $runs[(string) $message->run_id] ?? null;

            yield 'run,,,,,'.self::cell((string) $message->message).($label === null ? '' : ','.self::cell($label))."\n";
        }
    }

    /**
     * Returns the name of a report file, `import-{host}-{Y-m-d}.csv` (or `…-attention.csv`) by the day the import started in UTC; null when Teme has no such import.
     */
    public function fileName(string $runId, bool $attentionOnly, bool $whole = false): ?string
    {
        $run = ImportRun::query()->with('source')->find($runId);

        if ($run === null) {
            return null;
        }

        return 'import-'.self::host($run->source->address).'-'.$run->started_at->utc()->format('Y-m-d').($whole ? '-whole' : '').($attentionOnly ? '-attention' : '').'.csv';
    }

    /**
     * One kind's row of the table of what came across.
     *
     * @param  array<string, int>  $outcomes
     *
     * @return array{type: string, label: string, created: int, updated: int, skipped: int, failed: int, warnings: int}
     */
    private static function typeRow(string $type, string $label, array $outcomes, int $warnings): array
    {
        return [
            'type' => $type,
            'label' => $label,
            'created' => $outcomes[ImportOutcome::Created->value] ?? 0,
            'updated' => $outcomes[ImportOutcome::Updated->value] ?? 0,
            'skipped' => $outcomes[ImportOutcome::Skipped->value] ?? 0,
            'failed' => $outcomes[ImportOutcome::Failed->value] ?? 0,
            'warnings' => $warnings,
        ];
    }

    /**
     * How many objects of each type have at least one warning in this run.
     *
     * @return array<string, int>
     */
    private static function warnedByType(string $runId): array
    {
        return DB::table('import_messages as x')
            ->join('import_map as m', 'm.id', '=', 'x.map_id')
            ->where('x.run_id', $runId)
            ->where('x.level', ImportMessageLevel::Warning->value)
            ->selectRaw('m.object_type, count(DISTINCT x.map_id) AS total')
            ->groupBy('m.object_type')
            ->pluck('total', 'object_type')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * One CSV cell: a `'` before a first character a spreadsheet would run
     * as a formula, then quoted when it holds a comma, a quote or a line
     * break, its quotes doubled, as the redirects' export writes them.
     */
    private static function cell(string $value): string
    {
        if ($value !== '' && str_contains("=+-@\t\r", $value[0])) {
            $value = "'".$value;
        }

        return strpbrk($value, ",\"\r\n") === false ? $value : '"'.str_replace('"', '""', $value).'"';
    }

    /**
     * The run's counts: its columns once it has ended, else counted from the
     * map and its messages as the run's end tallies them.
     *
     * @return array{created: int, updated: int, skipped: int, failed: int, warnings: int}
     */
    private function counts(ImportRun $run): array
    {
        if ($run->state !== ImportRunState::Running) {
            return [
                'created' => $run->created_count,
                'updated' => $run->updated_count,
                'skipped' => $run->skipped_count,
                'failed' => $run->failed_count,
                'warnings' => $run->warning_count,
            ];
        }

        $counted = DB::table('import_map')->where('run_id', $run->id)
            ->selectRaw('outcome, count(*) AS total')->groupBy('outcome')
            ->pluck('total', 'outcome');

        return [
            'created' => (int) ($counted[ImportOutcome::Created->value] ?? 0),
            'updated' => (int) ($counted[ImportOutcome::Updated->value] ?? 0),
            'skipped' => (int) ($counted[ImportOutcome::Skipped->value] ?? 0),
            'failed' => (int) ($counted[ImportOutcome::Failed->value] ?? 0),
            'warnings' => DB::table('import_messages')->where('run_id', $run->id)->where('level', ImportMessageLevel::Warning->value)->count(),
        ];
    }

    /**
     * The steps the run goes through: those before its phase done, its phase
     * now, the rest to come; all done once it has finished.
     *
     * @return list<array{key: string, label: string, state: string}>
     */
    private function steps(ImportRun $run): array
    {
        $steps = $this->tracking->stepsFor($run);
        $position = array_search($run->phase, array_map(fn (ImportPhase $phase): string => $phase->key(), $steps), true);
        $rows = [];

        foreach ($steps as $index => $step) {
            $state = match (true) {
                $run->state === ImportRunState::Finished => 'done',
                $position === false => 'next',
                $index < $position => 'done',
                $index === $position => 'now',
                default => 'next',
            };

            $rows[] = ['key' => $step->key(), 'label' => $step->label(), 'state' => $state];
        }

        return $rows;
    }

    /**
     * The export file the site reads from now, as the plan's head says it.
     *
     * @return array{id: string, name: string, sizeBytes: int, madeAt: string|null, uploadedAt: string, deletesOn: string|null}|null
     */
    private function file(ImportSource $source): ?array
    {
        $file = app(SourceReaders::class)->fileOf($source);

        return $file === null ? null : [
            'id' => (string) $file->id,
            'name' => $file->name,
            'sizeBytes' => (int) $file->size_bytes,
            'madeAt' => $file->made_at?->utc()->toIso8601String(),
            'uploadedAt' => $file->created_at->utc()->toIso8601String(),
            'deletesOn' => app(ImportFiles::class)->deletesOn((string) $file->id),
        ];
    }

    /**
     * The export file a run read, deleted or not; null for a run of the companion.
     *
     * @return array{id: string, name: string, sizeBytes: int, uploadedAt: string, deletesOn: string|null, deleted: bool}|null
     */
    private function runFile(ImportRun $run): ?array
    {
        $file = $run->file_id === null ? null : ImportFile::query()->find($run->file_id);

        return $file === null ? null : [
            'id' => (string) $file->id,
            'name' => $file->name,
            'sizeBytes' => (int) $file->size_bytes,
            'uploadedAt' => $file->created_at->utc()->toIso8601String(),
            'deletesOn' => app(ImportFiles::class)->deletesOn((string) $file->id),
            'deleted' => $file->deleted_at !== null,
        ];
    }

    private static function host(string $address): string
    {
        return (string) (parse_url($address, PHP_URL_HOST) ?: $address);
    }
}
