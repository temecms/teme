<?php

/**
 * The image work behind every variant: copies an original to a temporary
 * file, has the ImageEngine make the registered set, and writes the results
 * to the public disk. It writes no database state; its caller records the
 * result through RecordMediaVariants.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Media\Images\ImageEngine;
use App\Domain\Media\Jobs\DeleteMediaFiles;
use App\Domain\Media\Queries\MediaForProcessing;
use App\Domain\Media\Queries\ShareImageUse;
use App\Domain\Media\Queries\SiteIconUse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

final class VariantMaker
{
    public function __construct(private readonly ImageEngine $engine) {}

    /**
     * Makes the copies of an image's current file version and places them on
     * the public disk: the whole set (every width, the thumbnail, and the share
     * images and site icons the image is wanted for), or only the keys in $only,
     * as a copy made on request or a warm-up is. Null when the item or version
     * has gone.
     *
     * @param  list<string>|null  $only
     * @param  string|null  $format  the extension to make them in; the site's copy format when null
     *
     * @return array<string, array{path: string, width: int, height: int, bytes: int}>|null
     */
    public function make(string $mediaId, int $fileVersion, ?array $only = null, ?string $format = null): ?array
    {
        $item = MediaForProcessing::find($mediaId);

        if ($item === null || $item['fileVersion'] !== $fileVersion) {
            return null;
        }

        if ($item['extension'] === SvgCleaner::EXTENSION) {
            return $this->drawing($item);
        }

        $format ??= MediaCopyFormat::extensionFor($item['extension']);

        // A large image in GD needs width × height × 4 bytes, several times over.
        MemoryLimit::raiseTo(1024 * 1024 * 1024);

        $work = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teme-variants-'.Str::random(12);
        File::ensureDirectoryExists($work);
        $source = $work.DIRECTORY_SEPARATOR.'original';

        try {
            $in = MediaDisks::originals()->readStream($item['originalPath']);
            $out = fopen($source, 'wb');
            stream_copy_to_stream($in, $out);
            fclose($out);

            if (is_resource($in)) {
                fclose($in);
            }

            if ($only !== null) {
                $made = [];

                foreach ($only as $key) {
                    $made[$key] = $this->engine->copy($source, $key, MediaVariants::SHARE[$key] ?? MediaVariants::ICONS[$key] ?? null, MediaVariants::THUMBNAIL, $item['focalX'], $item['focalY'], $work, $format, $item['edits']);
                }
            } else {
                $extra = [
                    ...(ShareImageUse::wanted($item['id']) ? MediaVariants::SHARE : []),
                    ...(SiteIconUse::wanted($item['id']) ? MediaVariants::ICONS : []),
                ];
                $made = $this->engine->variants($source, MediaVariants::widthsFor($item['width']), MediaVariants::THUMBNAIL, $item['focalX'], $item['focalY'], $work, $extra, $format, $item['edits']);
            }

            $variants = [];

            foreach ($made as $key => $variant) {
                $path = StorageKeys::variant($item['id'], $fileVersion, $item['name'], $key, $format);
                $this->place($path, (string) file_get_contents($variant['file']));
                $variants[$key] = ['path' => $path, 'width' => $variant['width'], 'height' => $variant['height'], 'bytes' => $variant['bytes']];
            }

            return $variants;
        } finally {
            // A local temporary folder this method made, emptied by the names
            // the engine writes (<key>.webp, or <key>.png for an icon): nothing here lists a folder.
            $keys = ['thumb', ...array_keys(MediaVariants::SHARE), ...array_keys(MediaVariants::ICONS), ...array_map(fn (int $width): string => "w{$width}", MediaVariants::widthsFor($item['width']))];

            foreach ([$source, ...array_merge(...array_map(fn (string $key): array => array_map(fn (string $extension): string => $work.DIRECTORY_SEPARATOR.$key.'.'.$extension, MediaCopyFormat::EXTENSIONS), $keys))] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            @rmdir($work);
        }
    }

    /**
     * An SVG's copies: the drawing itself, which was cleaned before it was
     * stored, under each of its names. It has no share images and no icon
     * sizes, which are pixels.
     *
     * @param  array{id: string, fileVersion: int, originalPath: string, name: string, extension: string, width: int, height: int}  $item
     *
     * @return array<string, array{path: string, width: int, height: int, bytes: int}>
     */
    private function drawing(array $item): array
    {
        $contents = (string) MediaDisks::originals()->get($item['originalPath']);
        $made = [];

        foreach (MediaVariants::keysOf($item['extension'], $item['width']) as $key) {
            $path = StorageKeys::variant($item['id'], $item['fileVersion'], $item['name'], $key, SvgCleaner::EXTENSION);
            [$width, $height] = MediaCopies::sizeOf($key, $item['width'], $item['height']);
            $this->place($path, $contents);
            $made[$key] = ['path' => $path, 'width' => $width, 'height' => $height, 'bytes' => strlen($contents)];
        }

        return $made;
    }

    /**
     * The picture's main colour, read from the smallest of these copies (issue
     * 1215): #rrggbb, or empty when it has none to give. Null, and nothing is
     * read, when the item's colour is known already or none of the copies
     * shows the picture itself, as a site icon doesn't.
     *
     * @since 3.1.0
     *
     * @param  array<string, array{path: string, width: int, height: int, bytes: int}>  $variants
     */
    public function colour(string $mediaId, array $variants): ?string
    {
        $widths = array_filter($variants, fn (string|int $key): bool => preg_match('/^w\d+$/', (string) $key) === 1, ARRAY_FILTER_USE_KEY);
        usort($widths, fn (array $a, array $b): int => $a['width'] <=> $b['width']);
        $copy = $widths[0] ?? $variants['thumb'] ?? null;

        if ($copy === null || (string) DB::table('media')->where('id', $mediaId)->value('colour') !== '') {
            return null;
        }

        try {
            $bytes = (string) MediaDisks::public()->get($copy['path']);
        } catch (Throwable) {
            $bytes = '';
        }

        return $bytes === '' ? '' : (string) $this->engine->colour($bytes);
    }

    /**
     * Writes one variant so a reader never meets it half-written (issue 814):
     * on a local disk, to a temporary name beside it and then renamed into
     * place, which is atomic on one filesystem; on a bucket, a put already is.
     */
    private function place(string $path, string $contents): void
    {
        $disk = MediaDisks::public();

        if (config('filesystems.disks.'.config('media.disk').'.driver') !== 'local') {
            $disk->put($path, $contents);

            return;
        }

        $temporary = $path.'.'.Str::random(10).'.tmp';

        try {
            $disk->put($temporary, $contents);
            $disk->move($temporary, $path);
        } finally {
            if ($disk->exists($temporary)) {
                $disk->delete($temporary);
            }
        }
    }

    /**
     * Deletes variants a change no longer needs, through DeleteMediaFiles,
     * which waits while a backup is reading them (I-358).
     *
     * @param  list<string>  $paths  paths on the public disk
     */
    public function discard(array $paths): void
    {
        if ($paths !== []) {
            DeleteMediaFiles::dispatch(['public' => $paths]);
        }
    }
}
