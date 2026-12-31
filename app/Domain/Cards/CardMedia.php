<?php

/**
 * The media a document's cards show, in one query: the lookup the server's
 * renderer and the browser's editor share, so both halves draw a card from
 * the same facts, a sound or video file's own address among them. URLs are
 * worked out here and never stored (rule 9).
 * Scoped to a request or a job (CardServiceProvider): what it has read, and
 * what it found missing, it keeps until then, so a listing reads its cards'
 * images once and each card draws its own from memory (issue 30).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards;

use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaDisks;
use App\Domain\Plugins\Images\ImageServices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CardMedia
{
    /**
     * Each ID this request or job has asked about: its item, or null when
     * it is missing or in the trash.
     *
     * @var array<string, array{variants: array<string, array{path: string, url: string, width: int, height: int, bytes: int}>, width: int, height: int, alt: string|null, title: string, credit: string|null, focalX: int, focalY: int, kind: string, fileUrl: string|null, mimeType: string, uploadedAt: string}|null>
     */
    private array $known = [];

    /** @var array<string, string|null> each live item's main colour, read with it */
    private array $colours = [];

    /**
     * Every live media item among the IDs, keyed by ID: its full variants map
     * with each variant's URL added, its size, alt text, title, credit and focal
     * point, its kind, media type and upload time, and the file's own public
     * address for anything but an image. A trashed or missing item is left
     * out, and a card naming it renders as nothing. Only IDs this request or job hasn't asked about
     * are read, all in one statement.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, array{variants: array<string, array{path: string, url: string, width: int, height: int, bytes: int}>, width: int, height: int, alt: string|null, title: string, credit: string|null, focalX: int, focalY: int, kind: string, fileUrl: string|null, mimeType: string, uploadedAt: string}>
     */
    public function forIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn (string $id): bool => $id !== '')));

        if ($ids === []) {
            return [];
        }

        // Each image asked for, live or not, read now or remembered: a
        // trashed one draws as nothing, and the page changes when it comes
        // back (D2).
        app(RenderRecord::class)->tag(...array_map(PageTags::media(...), $ids));

        $this->read(array_values(array_filter($ids, fn (string $id): bool => ! array_key_exists($id, $this->known))));

        $media = [];

        foreach ($ids as $id) {
            $item = $this->known[$id] ?? null;

            if ($item !== null) {
                $media[$id] = $item;
            }
        }

        return $media;
    }

    /**
     * The picture's main colour as #rrggbb (issue 1215), from what forIds()
     * remembers or reads; null when it isn't known.
     *
     * @since 3.1.0
     */
    public function colourOf(string $id): ?string
    {
        $this->forIds([$id]);

        return $this->colours[$id] ?? null;
    }

    /**
     * The picture's own width and height in pixels (issue 1950), from what
     * forIds() remembers or reads; each null when it isn't known.
     *
     * @return array{width: int|null, height: int|null}
     *
     * @since 5.0.0
     */
    public function sizeOf(string $id): array
    {
        $media = $this->forIds([$id])[$id] ?? ['width' => 0, 'height' => 0];

        return ['width' => $media['width'] ?: null, 'height' => $media['height'] ?: null];
    }

    /**
     * The media the document's cards name, as forIds() returns it.
     *
     * @param  array<mixed>  $document
     *
     * @return array<string, array{variants: array<string, array{path: string, url: string, width: int, height: int, bytes: int}>, width: int, height: int, alt: string|null, title: string, credit: string|null, focalX: int, focalY: int, kind: string, fileUrl: string|null, mimeType: string, uploadedAt: string}>
     */
    public function forDocument(array $document): array
    {
        $ids = [];

        foreach (References::of($document) as $reference) {
            if ($reference->kind === 'media') {
                $ids[] = $reference->id;
            }
        }

        return $this->forIds($ids);
    }

    /**
     * Reads these items in one statement and remembers each, one missing
     * or in the trash as null, so it isn't asked for again.
     *
     * @param  list<string>  $ids
     */
    private function read(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        foreach ($ids as $id) {
            $this->known[$id] = null;
        }

        $disk = MediaDisks::public();
        $images = app(ImageServices::class);

        foreach (DB::table('media')->whereIn('id', $ids)->whereNull('deleted_at')
            ->get(['id', 'kind', 'mime_type', 'original_path', 'title', 'alt', 'credit', 'width', 'height', 'variants', 'focal_x', 'focal_y', 'created_at', 'file_version', 'name', 'extension', 'colour']) as $item) {
            $variants = [];

            // Every width and the thumbnail are named before the copy exists: it is made when first asked for (issue 1012).
            foreach (MediaCopies::forRow($item) as $key => $variant) {
                $variants[(string) $key] = [
                    'path' => (string) $variant['path'],
                    // A plugin's image service may give the address (docs/guides/developers/plugins/image-service.md).
                    'url' => $images->address((string) $item->id, (string) $key, (string) $variant['path']),
                    'width' => (int) $variant['width'],
                    'height' => (int) $variant['height'],
                    'bytes' => (int) $variant['bytes'],
                ];
            }

            $this->colours[(string) $item->id] = (string) $item->colour === '' ? null : (string) $item->colour;
            $this->known[(string) $item->id] = [
                'variants' => $variants,
                'width' => (int) $item->width,
                'height' => (int) $item->height,
                'alt' => $item->alt === null ? null : (string) $item->alt,
                'title' => (string) $item->title,
                'credit' => trim((string) $item->credit) === '' ? null : trim((string) $item->credit),
                'focalX' => (int) $item->focal_x,
                'focalY' => (int) $item->focal_y,
                'kind' => (string) $item->kind,
                // An image's original is private; only its variants are public (docs/architecture/media.md).
                'fileUrl' => $item->kind === 'image' ? null : $disk->url((string) $item->original_path),
                'mimeType' => (string) $item->mime_type,
                'uploadedAt' => CarbonImmutable::parse((string) $item->created_at)->utc()->format(DATE_ATOM),
            ];
        }
    }
}
