<?php

/**
 * The copies of the site made from Tools › Export (issue 1372): where each
 * waits as one ZIP, what one would weigh, and how long it is kept. A copy is
 * named by the job that made it, in Teme's own private folder, which the site
 * and its workers share.
 *
 * @package Teme
 * @since   4.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Export\SiteCopies;

use Carbon\CarbonImmutable;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use SplFileInfo;

final readonly class SiteCopies
{
    /** Who may take a copy: it holds every draft and every address. */
    public const string ABILITY = 'site.export';

    /** Days a finished copy can be downloaded. */
    public const int KEPT_DAYS = 7;

    private const string FOLDER = 'site-copies';

    /** A tracked job's ID, the only name a copy has. */
    private const string ID = '/^[0-9a-hjkmnp-tv-z]{26}$/D';

    /** The folder the copies wait in, made when it is first needed, readable by Teme's user alone. */
    public function folder(): string
    {
        $folder = Storage::disk('local')->path(self::FOLDER);

        if (! is_dir($folder)) {
            @mkdir($folder, 0700, true);
        }

        return $folder;
    }

    /** Where this job's copy is, or will be. */
    public function path(string $id): ?string
    {
        return preg_match(self::ID, $id) === 1 ? $this->folder()."/{$id}.zip" : null;
    }

    /** When a finished copy goes, or null when there is none to download. */
    public function until(string $id): ?CarbonImmutable
    {
        $path = $this->path($id);

        if ($path === null || ! is_file($path)) {
            return null;
        }

        $until = CarbonImmutable::createFromTimestamp((int) filemtime($path))->addDays(self::KEPT_DAYS);

        return $until->isFuture() ? $until : null;
    }

    /**
     * About how many bytes each choice weighs: the writing, and everything with the originals of the media library.
     *
     * @return array{everything: int, writing: int}
     */
    public function sizes(): array
    {
        // As the database keeps the text, compressed, which is close to what a ZIP makes of it.
        $writing = (int) DB::table('contents')
            ->join('content_revisions', fn ($join) => $join->on('content_revisions.id', '=', 'contents.working_revision_id')->orOn('content_revisions.id', '=', 'contents.published_revision_id'))
            ->whereNull('contents.deleted_at')
            ->sum(DB::raw('pg_column_size(content_revisions.document)'));
        $media = (int) DB::table('media')->whereNull('deleted_at')->sum('size_bytes');

        return ['everything' => $writing + $media, 'writing' => $writing];
    }

    /**
     * Removes the copies past their days, and after one day whatever a run
     * that was cut off left: half a copy still holds people's details.
     *
     * @return int how many it removed
     */
    public function prune(): int
    {
        $removed = 0;
        $now = CarbonImmutable::now();

        // The folder is this class's own, so nothing else's is ever in it.
        foreach (new FilesystemIterator($this->folder(), FilesystemIterator::SKIP_DOTS) as $entry) {
            /** @var SplFileInfo $entry */
            $whole = $entry->isFile() && $entry->getExtension() === 'zip';

            if ($entry->getMTime() > $now->subDays($whole ? self::KEPT_DAYS : 1)->getTimestamp()) {
                continue;
            }

            $gone = $entry->isDir() ? File::deleteDirectory($entry->getPathname()) : @unlink($entry->getPathname());
            $removed += $gone ? 1 : 0;
        }

        return $removed;
    }
}
