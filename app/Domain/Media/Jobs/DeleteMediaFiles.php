<?php

/**
 * Deletes files a committed change no longer needs, by the paths the row
 * recorded — never by listing a folder. It changes no database state. While
 * a backup holds its lock it waits, so a backup that read these files' rows
 * still finds them (I-358); it is never lost to the wait.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Jobs;

use App\Domain\Backups\BackupLock;
use App\Domain\Media\MediaDisks;
use App\Domain\Media\Models\Media;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeleteMediaFiles implements ShouldQueue
{
    use Queueable;

    /** Seconds between asks while a backup runs. */
    public const int WAIT_SECONDS = 60;

    /** Real failures before the deletion gives up; waiting for a backup is never one. */
    public int $maxExceptions = 5;

    /** When this copy stops waiting, as a Unix time: a day after it was made. */
    public readonly int $until;

    /**
     * @param  array<string, list<string>>  $pathsByDisk  keyed public and originals
     * @param  string|null  $remadeFor  the picture whose copies are being made again, maybe under the same names: a path its record names when the deletion runs is a new copy's, and stays (issue 1502)
     */
    public function __construct(public readonly array $pathsByDisk, public readonly ?string $remadeFor = null)
    {
        $this->until = now()->addDay()->getTimestamp();
    }

    /**
     * How long this copy may wait for backups: a day, longer than a first
     * backup of a large site, so a takedown's file still goes the moment the
     * backup ends.
     */
    public function retryUntil(): DateTimeInterface
    {
        return CarbonImmutable::createFromTimestamp($this->until);
    }

    public function handle(BackupLock $lock): void
    {
        if ($lock->isHeld()) {
            // The last wait this copy has: a fresh copy waits on, so the deletion is never lost (I-358).
            if (now()->addSeconds(self::WAIT_SECONDS)->getTimestamp() >= $this->until) {
                self::dispatch($this->pathsByDisk, $this->remadeFor ?? null)->delay(self::WAIT_SECONDS);
                $this->delete();

                return;
            }

            $this->release(self::WAIT_SECONDS);

            return;
        }

        // A copy queued by an older Teme has no such property.
        $media = isset($this->remadeFor) ? Media::withTrashed()->find($this->remadeFor) : null;
        $current = $media === null ? [] : array_column((array) $media->variants, 'path');

        foreach ($this->pathsByDisk as $disk => $paths) {
            $paths = array_values(array_diff($paths, $current));

            if ($paths !== []) {
                ($disk === 'originals' ? MediaDisks::originals() : MediaDisks::public())->delete($paths);
            }
        }
    }
}
