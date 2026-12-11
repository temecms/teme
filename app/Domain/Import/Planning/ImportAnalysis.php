<?php

/**
 * A site's analysis, read from its Teme Companion's site report and kept in
 * the cache for six hours, so the analyze and choices steps ask the old site
 * once (I-261: the cache is disposable, and the summary holds no personal
 * data). A refusal is never kept.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Planning;

use App\Domain\Import\Queries\ImportSources;
use App\Domain\Import\Queries\SuggestedHosts;
use App\Domain\Import\Source\FileReader;
use App\Domain\Import\Source\SourceReaders;
use App\Domain\Import\Source\SourceRefused;
use App\Domain\Import\Translations\ImportedLanguages;
use App\Domain\Import\Translations\LanguageNotes;
use App\Domain\Support\Network\AddressRefused;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class ImportAnalysis
{
    /** How long a site's analysis is kept: six hours. */
    public const int KEEP_SECONDS = 21600;

    public function __construct(
        private ImportSources $sources,
        private SourceReaders $readers,
        private Repository $cache,
        private SuggestedHosts $suggestedHosts,
    ) {}

    /**
     * The cache key a site's analysis is kept under.
     */
    public static function key(string $sourceId): string
    {
        return 'import.analysis.'.$sourceId;
    }

    /**
     * Returns the site's analysis: the one kept, or its report read afresh
     * and kept.
     *
     * @throws SourceRefused|AddressRefused when the site can't be read
     */
    public function read(string $sourceId): SiteAnalysis
    {
        $kept = $this->kept($sourceId);

        if ($kept !== null) {
            return $kept;
        }

        $source = $this->sources->find($sourceId) ?? throw new InvalidArgumentException('Teme has no import source ['.$sourceId.'].');
        $reader = $this->readers->forSource($source);

        // A file's report is kept with the file, so nothing is kept here.
        if ($reader instanceof FileReader) {
            return self::ofFile($reader);
        }
        $report = $reader->whole('analyze')['report'] ?? null;
        $analysis = is_array($report) ? SiteAnalysis::fromReport($report, live: true, claimedMeta: PluginLeftovers::claimedByPlugins(), companionVersion: $source->plugin_version) : SiteAnalysis::noReport();
        $languages = app(ImportedLanguages::class)->refresh($sourceId, $reader);
        $polylang = is_array($report) ? SiteAnalysis::polylangLanguages($report) : null;

        // Never one language, silently, for a site whose report says it has several.
        if ($polylang !== null && ! $languages->answered) {
            throw SourceRefused::languagesTooOld($polylang, CompanionPlugin::LANGUAGES_VERSION);
        }

        // What the import does with the site's languages (I-3446).
        $analysis = $analysis->withStays(LanguageNotes::stays($languages));

        $this->cache->put(self::key($sourceId), $analysis->toArray(), self::KEEP_SECONDS);
        $this->suggestedHosts->remember($sourceId, is_array($report) ? $report : null);

        return $analysis;
    }

    /**
     * Returns the analysis kept for the site, or null when none is kept. It
     * never asks the site.
     */
    public function kept(string $sourceId): ?SiteAnalysis
    {
        $source = $this->sources->find($sourceId);
        $file = $source === null ? null : $this->readers->fileOf($source);

        if ($file !== null) {
            return self::ofFile(new FileReader((string) $file->id, $sourceId));
        }

        $stored = $this->cache->get(self::key($sourceId));

        return is_array($stored) ? SiteAnalysis::fromArray($stored) : null;
    }

    /**
     * Returns the statuses a source's posts and pages come across from beyond
     * WordPress's own five, as ",pitch,assigned" to follow a list of statuses,
     * or an empty string (issue 967): the ones the site's plan counts, when
     * its companion can send them, and the ones an earlier run kept on the
     * map, so a plan gone from the cache never makes an imported item look
     * deleted. A live site whose plan isn't kept is read afresh.
     */
    public function otherStatuses(string $sourceId): string
    {
        try {
            $planned = ($this->kept($sourceId) ?? $this->read($sourceId))->otherStatusKeys();
        } catch (SourceRefused|AddressRefused) {
            $planned = [];
        }

        $kept = DB::table('import_map')->where('source_id', $sourceId)->whereNotNull('source_status')->distinct()->orderBy('source_status')->pluck('source_status')->map(fn (mixed $status): string => (string) $status)->all();
        $keys = array_values(array_unique([...$planned, ...$kept]));

        return $keys === [] ? '' : ','.implode(',', $keys);
    }

    /**
     * The analysis of an export file's report. Its languages only warn: the
     * file's items come across in this site's own language.
     */
    private static function ofFile(FileReader $reader): SiteAnalysis
    {
        // A reader's file names its taxonomies as the terms step reads them: by WordPress's name, else by Teme's key.
        $fromReader = DB::table('import_files')->where('id', $reader->fileId)->whereNotNull('reader')->exists();

        return SiteAnalysis::fromReport($reader->report(), claimedMeta: PluginLeftovers::claimedByPlugins(), reader: $fromReader);
    }

    /**
     * Forgets the kept analysis, so the next read asks the site.
     */
    public function forget(string $sourceId): void
    {
        $this->cache->forget(self::key($sourceId));
        $this->suggestedHosts->forget($sourceId);
    }
}
