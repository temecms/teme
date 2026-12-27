<?php

/**
 * Tools › Import's two pages (I-227): the sites Teme knows with the connect form, and a site's steps.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Tools\Import;

use App\Domain\Import\Planning\CompanionPlugin;
use App\Domain\Import\Planning\ImportAnalysis;
use App\Domain\Import\Planning\ImportChoices;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Planning\SourceCategories;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Import\Queries\ImportUploadCopies;
use App\Domain\Import\Source\SourceRefused;
use App\Domain\Import\Tracking\ImportRunJobs;
use App\Domain\Jobs\Queries\TrackedJobList;
use App\Domain\Media\Downloads\FileDownloader;
use App\Domain\Plugins\ImportedBlocks\Queries\ImportedBlockConversionCards;
use App\Domain\Plugins\Readers\ImportReaderOffer;
use App\Domain\Plugins\Readers\ImportReaders;
use App\Domain\Support\Network\AddressRefused;
use App\Domain\Support\Security\PasswordConfirmation;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Teme\Contracts\Settings\SettingsReader;

final class ImportScreenController extends Controller
{
    public function index(ImportScreen $screen, SettingsReader $settings, ImportReaders $readers): Response
    {
        return Inertia::render('tools/import/index', [
            'sites' => $screen->sites(),
            'sourceReaders' => $screen->readerLabels($readers),
            'readers' => array_map(
                fn (ImportReaderOffer $offer): array => ['key' => $offer->key(), 'label' => $offer->label, 'fileTypes' => $offer->fileTypes],
                $readers->all(),
            ),
            'companion' => ['version' => CompanionPlugin::VERSION, 'releases' => CompanionPlugin::RELEASES],
            'siteTimezone' => $settings->string('general', 'timezone'),
            'maxFileMb' => max(1, (int) config('teme.import.max_file_mb')),
        ]);
    }

    public function show(Request $request, string $source, ImportScreen $screen, TrackedJobList $jobs, ImportAnalysis $analysis, ImportChoices $choices, SettingsReader $settings, ImportUploadCopies $copies): Response
    {
        $site = $screen->site($source);
        abort_if($site === null, 404);

        $latestId = $screen->latestRun($source);
        $asked = $request->query('run');
        // An earlier import of this site, when asked for by its address; never another site's.
        $runId = is_string($asked) && $screen->sourceOf($asked) === $source ? $asked : $latestId;
        $step = $runId !== $latestId ? 'report' : (string) $screen->step($source);
        // “Bring more categories” on the report opens the plan again, with the last import's choices (issue 1325).
        $step = $step === 'report' && $runId === $latestId && $request->boolean('plan') && $screen->plansAgain($source) ? 'plan' : $step;
        $person = (string) $request->user()?->getAuthIdentifier();

        $keptHosts = $request->session()->get(ImportSourceController::REMEMBERED_HOSTS.$source);
        $rememberedHosts = is_array($keptHosts) ? array_values(array_filter($keptHosts, is_string(...))) : null;

        return Inertia::render('tools/import/show', [
            'site' => $site,
            'step' => $step,
            'run' => $runId === null ? null : $screen->run($runId),
            'job' => $runId === null ? null : ($jobs->ofRun(ImportRunJobs::RUN_TYPE, $runId)[0] ?? null),
            'latest' => $runId === $latestId,
            'runs' => $screen->runs($source),
            'report' => $runId === null ? null : $screen->report($runId),
            'timeline' => $runId === null ? null : $screen->timeline($runId),
            'downloads' => $runId === null ? null : [
                'everything' => route('tools.importer.download', ['run' => $runId, 'file' => 'everything'], false),
                'attention' => route('tools.importer.download', ['run' => $runId, 'file' => 'attention'], false),
            ],
            // Deferred, so a slow site never holds the page (I-227).
            'plan' => $step === 'plan' ? Inertia::defer(fn (): array => self::plan($request, $source, $person, $analysis, $choices, $screen, $copies, $settings)) : null,
            // Carry on or catch-up interrupted by the password: the page POSTs once; GET never starts them.
            // Lazy: a poll's partial reload, which asks for other props, never takes the marker.
            'resume' => fn (): ?array => self::resumeProp($request, $source, $settings),
            // Report (and any step) can restore ticks after the password confirm.
            'rememberedHosts' => $rememberedHosts,
            'siteTimezone' => $settings->string('general', 'timezone'),
            'maxFileMb' => max(1, (int) config('teme.import.max_file_mb')),
            // Imported blocks a running plugin can take over, and how converting them goes (issue 970).
            'importedBlocks' => fn (): array => $request->user() === null ? [] : app(ImportedBlockConversionCards::class)->for($request->user()),
            // The site's uploads copy, and the largest one the browser may send.
            'uploadsCopy' => $copies->forSource($source),
            'maxUploadsMb' => max(1, (int) config('teme.import.max_uploads_mb')),
            // The plan's "update the companion" line links to its download page.
            'companion' => ['version' => CompanionPlugin::VERSION, 'releases' => CompanionPlugin::RELEASES],
        ]);
    }

    public function download(string $run, string $file, ImportScreen $screen): StreamedResponse
    {
        $attention = str_ends_with($file, 'attention');
        $whole = str_starts_with($file, 'whole');
        $source = $whole ? $screen->sourceOf($run) : null;
        $name = $screen->fileName($run, $attention, $whole);
        abort_if($name === null || ($whole && $source === null), 404);

        return response()->streamDownload(function () use ($screen, $run, $attention, $whole, $source): void {
            // A spreadsheet reads the file as UTF-8 only with its byte-order mark.
            echo "\xEF\xBB\xBF";

            foreach ($whole ? $screen->wholeLines((string) $source, $attention, $run) : $screen->lines($run, $attention) as $line) {
                echo $line;
            }
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The analysis, the choices' form and the choices kept across a password's
     * confirmation; or why the site couldn't be read. Suggested hosts are
     * filled from that same analysis read.
     *
     * @return array{analysis: array<string, mixed>|null, categoryList: list<array{slug: string, name: string, depth: int, count: int}>, chosenCategories: list<string>|null, problem: string|null, form: array<string, mixed>|null, fileForm: array<string, mixed>|null, oldSiteAnswers: bool|null, copyReady: bool, remembered: mixed, resumeStart: bool, rememberedHosts: list<string>|null, suggestedHosts: list<array{host: string, links: int}>}
     */
    private static function plan(Request $request, string $source, string $person, ImportAnalysis $analysis, ImportChoices $choices, ImportScreen $screen, ImportUploadCopies $copies, SettingsReader $settings): array
    {
        try {
            $read = $analysis->read($source);
        } catch (SourceRefused|AddressRefused $refused) {
            return ['analysis' => null, 'categoryList' => [], 'chosenCategories' => null, 'problem' => $refused->sentence(), 'form' => null, 'fileForm' => null, 'oldSiteAnswers' => null, 'copyReady' => false, 'remembered' => null, 'resumeStart' => false, 'rememberedHosts' => null, 'suggestedHosts' => []];
        }

        $site = $screen->site($source);
        $keptHosts = $request->session()->get(ImportSourceController::REMEMBERED_HOSTS.$source);
        $rememberedHosts = is_array($keptHosts) ? array_values(array_filter($keptHosts, is_string(...))) : null;

        return [
            'analysis' => $read->toArray(),
            'problem' => null,
            // The old site's categories, to bring only some posts, and those the last import brought (issue 1325).
            'categoryList' => $read->reported ? app(SourceCategories::class)->of($source) : [],
            'chosenCategories' => LeftBehind::of($screen->catchUpWith($source)['choices'] ?? [])->categories(),
            'form' => $read->reported && ! isset($site['file']['id']) ? $choices->form($read, $person) : null,
            // An export file's plan has its own choices: its authors, its media, its addresses. Those a password's
            // confirmation interrupted come before the last import's: the start is sent again with them (issue 1462).
            'fileForm' => $read->reported && isset($site['file']['id'])
                ? $choices->fileForm($read, $site['file']['id'], $person, $request->session()->get(ImportRunController::REMEMBERED.$source) ?? $screen->catchUpWith($source)['choices'] ?? [])
                : null,
            // Whether the old site answers now, so its media files can be downloaded during the import.
            'oldSiteAnswers' => isset($site['file']['id']) ? app(FileDownloader::class)->answers($site['address']) : null,
            // A ready uploads copy lets the media choices stay open when the old site doesn't answer.
            'copyReady' => $copies->forSource($source) !== null,
            'remembered' => $request->session()->get(ImportRunController::REMEMBERED.$source) ?? self::lastChoices($request, $source, $screen),
            // A start the password's confirmation interrupted: the plan sends it again once, now the password is confirmed.
            'resumeStart' => self::resumes($request, $source, $settings),
            'rememberedHosts' => $rememberedHosts,
            'suggestedHosts' => $site['suggestedHosts'] ?? [],
        ];
    }

    /**
     * The last import's choices, for a live site planned again; null
     * otherwise. An export file's form starts from them itself.
     *
     * @return array<string, mixed>|null
     */
    private static function lastChoices(Request $request, string $source, ImportScreen $screen): ?array
    {
        $last = $request->boolean('plan') ? $screen->catchUpWith($source) : null;

        return $last === null ? null : [...$last['choices'], 'roles' => (array) ($last['choices']['roles'] ?? []), 'pause' => (int) ($last['options']['pause_ms'] ?? 0)];
    }

    /**
     * Whether a start the password's confirmation interrupted waits to be
     * sent again, now that the password is confirmed: once, so a reload
     * doesn't start a second import.
     */
    private static function resumes(Request $request, string $source, SettingsReader $settings): bool
    {
        $marker = $request->session()->get(ImportRunController::RESUME.$source);

        // Only a start (true, or action start): carry-on and catch-up use resume on the page.
        if ($marker !== true && (! is_array($marker) || ($marker['action'] ?? null) !== 'start')) {
            return false;
        }

        if (! self::markerReady($request, is_array($marker) ? $marker : ['at' => 0], $settings)) {
            return false;
        }

        $request->session()->forget(ImportRunController::RESUME.$source);

        return true;
    }

    /**
     * A carry-on or catch-up press the password interrupted: the
     * page POSTs it once. GET never starts the action; the marker is cleared
     * when the prop is handed over.
     *
     * @return array{action: string, run: string|null}|null
     */
    private static function resumeProp(Request $request, string $source, SettingsReader $settings): ?array
    {
        $marker = $request->session()->get(ImportRunController::RESUME.$source);

        if (! is_array($marker) || ! isset($marker['action']) || $marker['action'] === 'start') {
            return null;
        }

        if (! self::markerReady($request, $marker, $settings)) {
            return null;
        }

        $action = (string) $marker['action'];
        $run = isset($marker['run']) && is_string($marker['run']) && $marker['run'] !== '' ? $marker['run'] : null;

        if (! in_array($action, ['carry-on', 'catch-up'], true)) {
            return null;
        }

        $request->session()->forget(ImportRunController::RESUME.$source);

        return ['action' => $action, 'run' => $run];
    }

    /**
     * Whether the password was confirmed after the marker was planted, and
     * still recent.
     *
     * @param  array{at?: int|mixed}  $marker
     */
    private static function markerReady(Request $request, array $marker, SettingsReader $settings): bool
    {
        $confirmedAt = PasswordConfirmation::at($request->session());
        $at = isset($marker['at']) ? (int) $marker['at'] : 0;
        $window = new PasswordConfirmation($settings)->lasts(recent: true);
        $now = Date::now()->getTimestamp();

        // The press itself must be recent too: a confirmation for something else hours later never replays it.
        return $confirmedAt > 0
            && $at > 0
            && $confirmedAt >= $at
            && $now - $at <= $window
            && $now - $confirmedAt <= $window;
    }
}
