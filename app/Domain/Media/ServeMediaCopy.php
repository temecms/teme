<?php

/**
 * Answers a request for an image copy that is not on disk yet: finds the
 * item, its version and the size, and makes the copy under a per-copy lock so
 * fifty readers at once make one file, records it through RecordMediaVariants
 * as the operator, and answers with the file. A copy too big to make while
 * the reader waits, or a lock held too long, is queued instead and answered
 * with another copy of the image that exists, or a short wait (issue 1012).
 * The web server asks only when the file is missing; this runs outside the
 * session and the admin's middleware.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Media\Exceptions\StaleMediaException;
use App\Domain\Media\Images\UnreadableImage;
use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Media\Operations\Input\RecordMediaVariantsInput;
use App\Domain\Media\Operations\RecordMediaVariants;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class ServeMediaCopy
{
    public function __construct(
        private readonly VariantMaker $maker,
        private readonly RecordMediaVariants $record,
    ) {}

    /**
     * The answer for the file named $file under the item $id at file version $version.
     */
    public function answer(string $id, int $version, string $file): MediaCopyAnswer
    {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $stem = pathinfo($file, PATHINFO_FILENAME);

        if (! in_array($extension, MediaCopyFormat::EXTENSIONS, true) || ($extension === 'avif' && ! app(Images\ImageEngine::class)->canEncode('avif'))) {
            return MediaCopyAnswer::missing();
        }

        $item = DB::table('media')->where('id', $id)->where('kind', 'image')->whereNull('deleted_at')
            ->first(['id', 'file_version', 'name', 'extension', 'width', 'height', 'processing', 'variants']);

        if ($item === null || (int) $item->file_version !== $version || ! str_starts_with($stem, $item->name.'-')) {
            return MediaCopyAnswer::missing();
        }

        $key = substr($stem, strlen((string) $item->name) + 1);

        // An SVG's copies are SVGs, and no other picture's are.
        if (! in_array($key, MediaVariants::keysOf((string) $item->extension, (int) $item->width), true) || ($extension === SvgCleaner::EXTENSION) !== ($item->extension === SvgCleaner::EXTENSION)) {
            return MediaCopyAnswer::missing();
        }

        $path = StorageKeys::variant($id, $version, (string) $item->name, $key, $extension);

        // The web server asks only for what it didn't find; this is the same check for a server that asks for everything.
        if (MediaDisks::public()->exists($path)) {
            return MediaCopyAnswer::file($path, $extension);
        }

        // An original that could not be read was recorded once; nothing reads it again until someone retries.
        if ($item->processing === 'failed') {
            return MediaCopyAnswer::missing();
        }

        if ((int) $item->width * (int) $item->height > (int) (config('media.copy_budget_megapixels') * 1_000_000)) {
            return $this->later($item, $key);
        }

        $previous = app(Elevation::class);
        app()->instance(Elevation::class, new OperatorElevation);

        try {
            return $this->makeUnderLock($item, $key, $extension, $path);
        } finally {
            app()->instance(Elevation::class, $previous);
        }
    }

    private function makeUnderLock(object $item, string $key, string $extension, string $path): MediaCopyAnswer
    {
        $id = (string) $item->id;
        $version = (int) $item->file_version;
        $lock = Cache::lock("media-copy:{$id}:{$version}:{$key}", (int) config('media.copy_lock_seconds'));

        try {
            $lock->block((int) config('media.copy_lock_wait'));
        } catch (LockTimeoutException) {
            return $this->later($item, $key);
        }

        try {
            // Another request may have made it while this one waited.
            if (MediaDisks::public()->exists($path)) {
                return MediaCopyAnswer::file($path, $extension);
            }

            try {
                $made = $this->maker->make($id, $version, [$key], $extension);
            } catch (UnreadableImage $exception) {
                // An original that cannot be decoded: recorded once, as the job does, and no copy.
                $this->record->execute(new RecordMediaVariantsInput($id, $version, MediaVariants::SET, null, Str::limit($exception->getMessage(), 500), null));

                return MediaCopyAnswer::missing();
            } catch (Throwable $exception) {
                // A full disk or a store that didn't answer: the picture is fine, so the next request tries
                // again (issue 1503). Said once in five minutes, however many readers ask.
                if (Cache::add('media-copy-trouble', true, 300)) {
                    report($exception);
                }

                return MediaCopyAnswer::wait();
            }

            if ($made === null) {
                return MediaCopyAnswer::missing();
            }

            try {
                $this->record->execute(new RecordMediaVariantsInput($id, $version, MediaVariants::SET, $made, null, null, null, true, $this->maker->colour($id, $made)));
            } catch (StaleMediaException) {
                $this->maker->discard(array_column($made, 'path'));

                return MediaCopyAnswer::missing();
            }

            return MediaCopyAnswer::file($path, $extension);
        } finally {
            $lock->release();
        }
    }

    /**
     * The copy is too big to make while the reader waits, or someone else is
     * making it too long: queue it, and answer with the widest copy of this
     * image that exists. Originals are private, so there is nothing else to send.
     */
    private function later(object $item, string $key): MediaCopyAnswer
    {
        $id = (string) $item->id;
        $version = (int) $item->file_version;

        // One queued make per copy, however many readers ask while it waits.
        if (Cache::add("media-copy-queued:{$id}:{$version}:{$key}", true, 300)) {
            $previous = app(Elevation::class);
            app()->instance(Elevation::class, new OperatorElevation);

            try {
                GenerateMediaVariants::dispatch($id, $version, JobActor::operator(), null, [$key]);
            } finally {
                app()->instance(Elevation::class, $previous);
            }
        }

        $widest = null;

        foreach ((array) json_decode((string) $item->variants, true) as $variantKey => $variant) {
            if (str_starts_with((string) $variantKey, 'w') && ($widest === null || $variant['width'] > $widest['width']) && MediaDisks::public()->exists((string) $variant['path'])) {
                $widest = $variant;
            }
        }

        return $widest === null ? MediaCopyAnswer::wait() : MediaCopyAnswer::redirect(MediaDisks::public()->url((string) $widest['path']));
    }
}
