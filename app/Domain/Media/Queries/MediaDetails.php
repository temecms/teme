<?php

/**
 * Everything the media drawer shows about one item, and what the viewer may
 * do with it.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Queries;

use App\Domain\Contents\Queries\PrivateTitles;
use App\Domain\Media\Images\ImageEdits;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaDisks;
use App\Domain\Media\MediaUrls;
use App\Domain\Media\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class MediaDetails
{
    public function __construct(private readonly UploadedForItem $items) {}

    /**
     * The item's details, file URLs and use counts, and whether the viewer
     * may edit or remove it; null if there is no such item.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $id, User $viewer): ?array
    {
        $media = Media::withTrashed()->find($id);

        if ($media === null) {
            return null;
        }

        $uploadedFor = $this->items->find($media->uploaded_for);

        if ($uploadedFor !== null) {
            // A private item's title only for whoever may edit it (I-1700).
            $uploadedFor['title'] = PrivateTitles::of($uploadedFor['id'], $uploadedFor['title'], $viewer);
        }

        return [
            'id' => $media->id,
            'kind' => $media->kind,
            'title' => $media->title,
            'filename' => $media->original_filename,
            'extension' => $media->extension,
            'mimeType' => $media->mime_type,
            'width' => $media->width,
            'height' => $media->height,
            'sizeBytes' => $media->size_bytes,
            'alt' => $media->alt,
            'caption' => $media->caption,
            'credit' => $media->credit,
            'licence' => $media->licence,
            'focalX' => $media->focal_x,
            'focalY' => $media->focal_y,
            'thumbUrl' => $media->processing === 'failed' ? null : MediaUrls::variant(MediaCopies::forModel($media), mediaId: (string) $media->id),
            'previewUrl' => $media->processing === 'failed' ? null : MediaUrls::largest(MediaCopies::forModel($media), (string) $media->id),
            // How it is turned, flipped and cropped from its original, which Edit image then draws from; null for not at all (issue 79).
            'edits' => $media->edits === null ? null : [...(array) ImageEdits::stored($media->edits)?->toArray(), 'wholeUrl' => route('media.whole', ['media' => $media->id, 'v' => $media->file_version], false)],
            'fileUrl' => $media->isImage() ? null : MediaDisks::public()->url($media->original_path),
            // For Copy: made at request time (rule 9). An image's original is private, so its widest copy's address.
            'fileAddress' => self::absolute($media->isImage() ? ($media->processing === 'failed' ? null : MediaUrls::largest(MediaCopies::forModel($media), (string) $media->id)) : MediaDisks::public()->url($media->original_path)),
            'processing' => $media->processing,
            'processingError' => $media->processing_error,
            'workingUses' => $media->working_uses,
            'publishedUses' => $media->published_uses,
            'trashed' => $media->trashed(),
            'trashedAt' => $media->deleted_at?->toIso8601String(),
            // The item it was uploaded for, apart from where it is used (I-553).
            'uploadedFor' => $uploadedFor,
            'createdAt' => $media->created_at?->toIso8601String(),
            'updatedAt' => $media->updated_at?->toIso8601String(),
            // Whose picture it is, counted only: names are People's to show (I-3410).
            'pictureOf' => DB::table('users')->where('picture_media_id', $media->id)->count() + DB::table('people')->where('picture_media_id', $media->id)->count(),
            // Whether it is the site's logo, which the trash would take from the header (issue 22).
            'siteLogo' => SiteLogoUse::wanted((string) $media->id),
            'uploaderName' => $media->uploaded_by === null ? null : User::query()->whereKey($media->uploaded_by)->value('name'),
            'can' => [
                'edit' => Gate::forUser($viewer)->allows('update', $media),
                'delete' => Gate::forUser($viewer)->allows('delete', $media),
            ],
        ];
    }

    /** The address with this site's own address in front when the disk gives only a path. */
    private static function absolute(?string $address): ?string
    {
        return $address !== null && str_starts_with($address, '/') ? rtrim(url('/'), '/').$address : $address;
    }
}
