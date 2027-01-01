<?php

/**
 * The copies of an image a page can name, worked out from the item alone: its
 * widths and thumbnail, each at the address StorageKeys gives it, whether or
 * not the file has been made yet. The server makes a copy the first time it
 * is asked for (MakeMediaCopy). What has been recorded on the item wins over
 * what is worked out, so a copy made in an older format keeps its own address.
 * On object storage nothing can make a copy on request, so only what the
 * queue has recorded is named (issue 1012).
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Media\Models\Media;
use App\Domain\Support\Security\JobActor;

final class MediaCopies
{
    /**
     * Whether this site's copies are made when first asked for: only on a
     * disk this site serves, since the web server never sees a request for a
     * bucket's address.
     */
    public static function onDemand(): bool
    {
        $disk = (string) config('media.disk');

        if (config("filesystems.disks.{$disk}.driver") !== 'local') {
            return false;
        }

        $url = (string) config("filesystems.disks.{$disk}.url");
        $host = parse_url($url, PHP_URL_HOST);

        // A relative address, or one on this site's own host.
        return ! is_string($host) || $host === parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    /**
     * Queues what an image needs after commit: on a site that makes copies on
     * request, a warm-up of the thumbnail and the width pages use most, and
     * nothing for $warm false (an import's pictures wait until a page asks);
     * on object storage, where nothing can be made on request, the whole set
     * (an import's only the warm-up, and the rest comes from teme:media:regenerate).
     */
    public static function queueWarmUp(string $id, int $version, int $width, JobActor $actor, bool $warm = true): void
    {
        if (self::onDemand()) {
            if ($warm) {
                GenerateMediaVariants::dispatch($id, $version, $actor, null, MediaVariants::warmKeys($width))->afterCommit();
            }

            return;
        }

        GenerateMediaVariants::dispatch($id, $version, $actor, null, $warm ? null : MediaVariants::warmKeys($width))->afterCommit();
    }

    /**
     * The keys of the share images and site icons an image is wanted for, for a job that
     * makes only those on a site that makes its widths on request; null elsewhere, where
     * the whole set is made at once.
     *
     * @return list<string>|null
     */
    public static function extraKeys(bool $share, bool $icons): ?array
    {
        if (! self::onDemand()) {
            return null;
        }

        return [...($share ? array_keys(MediaVariants::SHARE) : []), ...($icons ? array_keys(MediaVariants::ICONS) : [])];
    }

    /**
     * The map of copies for a media row, as MediaUrls and ImageMarkup read it:
     * every width and the thumbnail worked out, then the recorded ones over them.
     *
     * @param  object{id: mixed, file_version: mixed, name: mixed, extension: mixed, kind: mixed, width: mixed, height: mixed, variants: mixed}  $row
     *
     * @return array<string, array{path: string, width: int, height: int, bytes: int}>
     */
    public static function forRow(object $row): array
    {
        $recorded = is_array($row->variants) ? $row->variants : (array) json_decode((string) $row->variants, true);

        if ($row->kind !== 'image') {
            return $recorded;
        }

        return self::map((string) $row->id, (int) $row->file_version, (string) $row->name, (string) $row->extension, (int) $row->width, (int) $row->height, $recorded);
    }

    /**
     * The map of copies for a media model.
     *
     * @return array<string, array{path: string, width: int, height: int, bytes: int}>
     */
    public static function forModel(Media $media): array
    {
        return self::forRow((object) [
            'id' => $media->id,
            'file_version' => $media->file_version,
            'name' => $media->name,
            'extension' => $media->extension,
            'kind' => $media->kind,
            'width' => $media->width,
            'height' => $media->height,
            'variants' => (array) $media->variants,
        ]);
    }

    /**
     * @param  array<string, array{path: string, width: int, height: int, bytes: int}>  $recorded
     *
     * @return array<string, array{path: string, width: int, height: int, bytes: int}>
     */
    public static function map(string $id, int $version, string $name, string $extension, int $width, int $height, array $recorded): array
    {
        if ($width < 1 || $height < 1 || ! self::onDemand()) {
            return $recorded;
        }

        $format = MediaCopyFormat::extensionFor($extension);
        $computed = [];

        foreach (MediaVariants::keysOf($extension, $width) as $key) {
            [$copyWidth, $copyHeight] = self::sizeOf($key, $width, $height);
            $computed[$key] = ['path' => StorageKeys::variant($id, $version, $name, $key, $format), 'width' => $copyWidth, 'height' => $copyHeight, 'bytes' => 0];
        }

        // Copies of an earlier file version are not this file's: a replaced picture names its own.
        $current = array_filter($recorded, fn (array $copy): bool => str_starts_with($copy['path'], "{$id}/v{$version}/"));

        return [...$computed, ...$current];
    }

    /**
     * The size a width or thumbnail copy comes out at, for an original this big.
     *
     * @return array{0: int, 1: int}
     */
    public static function sizeOf(string $key, int $width, int $height): array
    {
        if ($key === 'thumb') {
            return [MediaVariants::THUMBNAIL, MediaVariants::THUMBNAIL];
        }

        $copyWidth = min($width, (int) substr($key, 1));

        return [$copyWidth, max(1, (int) round($height * $copyWidth / $width))];
    }

    /**
     * Every path a copy of this key might have, in each format a copy can be
     * made in, so a remake deletes what a changed setting left behind.
     *
     * @return list<string>
     */
    public static function keyPaths(string $id, int $version, string $name, string $key): array
    {
        return array_map(fn (string $format): string => StorageKeys::variant($id, $version, $name, $key, $format), MediaCopyFormat::EXTENSIONS);
    }

    /**
     * Every path an image's copies might have, to delete when its file is replaced or its copies
     * are remade: what is recorded, and the addresses worked out for each size in each format a
     * copy can be made in.
     *
     * @return list<string>
     */
    public static function pathsOf(Media $media): array
    {
        $paths = array_column((array) $media->variants, 'path');

        foreach (MediaVariants::onDemandKeys((int) $media->width) as $key) {
            $paths = [...$paths, ...self::keyPaths((string) $media->id, (int) $media->file_version, (string) $media->name, $key)];
        }

        return array_values(array_unique($paths));
    }
}
