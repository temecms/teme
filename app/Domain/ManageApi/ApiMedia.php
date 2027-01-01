<?php

/**
 * The management API's media: a file stored through UploadMedia and its
 * details changed through UpdateMediaDetails, both as the key's person,
 * answered with addresses generated from the current site address, never
 * stored (rule 9).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\ManageApi\Changes\ChangeKind;
use App\Domain\ManageApi\Changes\ChangeLog;
use App\Domain\Media\Downloads\DownloadRefused;
use App\Domain\Media\Downloads\FileDownloader;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaDisks;
use App\Domain\Media\MediaUrls;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\DeleteMediaPermanently;
use App\Domain\Media\Operations\Input\MediaActionInput;
use App\Domain\Media\Operations\Input\UpdateMediaDetailsInput;
use App\Domain\Media\Operations\Input\UploadMediaInput;
use App\Domain\Media\Operations\RestoreMedia;
use App\Domain\Media\Operations\TrashMedia;
use App\Domain\Media\Operations\UpdateMediaDetails;
use App\Domain\Media\Operations\UploadMedia;
use App\Domain\Support\Queries\Cursor;
use Teme\Contracts\Settings\SettingsReader;
use Throwable;

final readonly class ApiMedia
{
    /** The most media items one answer lists. */
    public const int MOST = 50;

    public function __construct(private SettingsReader $settings, private FileDownloader $downloader, private ChangeLog $changes) {}

    /**
     * The largest file the media settings allow, in bytes.
     */
    public function maxBytes(): int
    {
        return $this->settings->int('media', 'max_upload_mb') * 1024 * 1024;
    }

    /**
     * One page of the media library, the newest first, and the cursor of the
     * next while more follow, for a person who may open the library. Words
     * are looked for in file names, titles, alt texts and captions.
     *
     * @param  array{search?: string, kind?: string, trashed?: bool}  $wanted
     *
     * @return array{media: list<array<string, mixed>>, next: string|null}
     *
     * @since 5.0.0
     */
    public function find(ApiCaller $caller, array $wanted, int $limit = 20, ?string $after = null): array
    {
        $caller->need(ApiAbility::MediaRead);

        if ($caller->person()?->can('media.upload') !== true) {
            throw ManageApiProblem::notPermitted();
        }

        $limit = max(1, min(self::MOST, $limit));
        $media = ($wanted['trashed'] ?? false) ? Media::onlyTrashed() : Media::query();

        if (isset($wanted['kind'])) {
            $media->where('kind', $wanted['kind']);
        }

        if (isset($wanted['search']) && trim($wanted['search']) !== '') {
            // As the library searches, so the same index answers it.
            $media->whereRaw(
                'media_search_text(media.original_filename, media.title, media.alt, media.caption) LIKE ?',
                ['%'.addcslashes(mb_strtolower(trim($wanted['search'])), '%_\\').'%'],
            );
        }

        $from = Cursor::moment($after, 2);

        if ($after !== null && $after !== '' && $from === null) {
            throw ManageApiProblem::invalid(['after' => __('after must be the next value of the answer before.')]);
        }

        if ($from !== null) {
            $media->whereRaw('(media.created_at, media.id) < (?::timestamptz, ?)', $from);
        }

        $rows = $media->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $last = $rows->last();

        return [
            'media' => array_values($rows->map(fn (Media $one): array => self::shape($one))->all()),
            'next' => $more && $last !== null ? Cursor::encode([(string) $last->getRawOriginal('created_at'), (string) $last->id]) : null,
        ];
    }

    /**
     * One media item, in the trash or not.
     *
     * @return array<string, mixed>
     *
     * @since 5.0.0
     */
    public function read(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::MediaRead);

        if ($caller->person()?->can('media.upload') !== true) {
            throw ManageApiProblem::notPermitted();
        }

        return self::shape($this->one($id));
    }

    /**
     * Moves a media item to the trash; items that show it stop showing it.
     *
     * @return array<string, mixed>
     *
     * @since 5.0.0
     */
    public function trash(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentTrash);

        return $this->act($caller, $this->one($id), TrashMedia::class, ChangeKind::MediaTrashed);
    }

    /**
     * Brings a media item back from the trash.
     *
     * @return array<string, mixed>
     *
     * @since 5.0.0
     */
    public function untrash(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentTrash);

        return $this->act($caller, $this->one($id), RestoreMedia::class, ChangeKind::MediaRestored);
    }

    /**
     * Deletes a media item and its files for good: only one that is in the trash already.
     *
     * @return array{id: string, deleted: true}
     *
     * @since 5.0.0
     */
    public function delete(ApiCaller $caller, string $id): array
    {
        $caller->need(ApiAbility::ContentDelete);
        $media = $this->one($id);
        $this->changes->ready($caller);

        try {
            app(DeleteMediaPermanently::class)->execute(new MediaActionInput((string) $media->id, $caller->personId));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }

        $this->changes->made($caller, ChangeKind::MediaDeleted, (string) $media->id, (string) $media->title);

        return ['id' => (string) $media->id, 'deleted' => true];
    }

    /**
     * @param  class-string<TrashMedia|RestoreMedia>  $operation
     *
     * @return array<string, mixed>
     */
    private function act(ApiCaller $caller, Media $media, string $operation, ChangeKind $kind): array
    {
        $this->changes->ready($caller);

        try {
            app($operation)->execute(new MediaActionInput((string) $media->id, $caller->personId));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }

        $this->changes->made($caller, $kind, (string) $media->id, (string) $media->title, []);

        return self::shape($this->one((string) $media->id));
    }

    /** The media item, in the trash or not, refused when there is none. */
    private function one(string $id): Media
    {
        $media = preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/i', $id) === 1 ? Media::withTrashed()->find($id) : null;

        return $media ?? throw ManageApiProblem::notFound(ManageApiWords::noMedia($id));
    }

    /**
     * Stores the file at $path, uploaded as $filename, as the caller's person.
     *
     * @return array<string, mixed> the media item as the API answers it
     */
    public function upload(ApiCaller $caller, string $path, string $filename, bool $allowDuplicate): array
    {
        $this->changes->ready($caller);

        try {
            $media = app(UploadMedia::class)->execute(new UploadMediaInput($path, $filename, $caller->personId, $allowDuplicate));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }

        $this->changes->made($caller, ChangeKind::MediaAdded, (string) $media->id, (string) $media->title, []);

        return self::shape($media);
    }

    /**
     * Stores the file at a public web address, downloaded as an import
     * downloads one, for a caller that can't send the file itself.
     *
     * @return array<string, mixed> the media item as the API answers it
     *
     * @since 5.0.0
     */
    public function uploadFrom(ApiCaller $caller, string $address, bool $allowDuplicate): array
    {
        // Asked before Teme calls another site for someone who may not store what it finds.
        if ($caller->person()?->can('media.upload') !== true) {
            throw ManageApiProblem::notPermitted();
        }

        $this->changes->ready($caller);

        try {
            $file = $this->downloader->download($address);
        } catch (DownloadRefused $refusal) {
            throw ManageApiProblem::invalid(['url' => $refusal->sentence()]);
        }

        try {
            $media = app(UploadMedia::class)->execute(new UploadMediaInput($file->path, $file->name, $caller->personId, $allowDuplicate, $file->sourceUrl));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        } finally {
            $file->release();
        }

        $this->changes->made($caller, ChangeKind::MediaAdded, (string) $media->id, (string) $media->title, []);

        return self::shape($media);
    }

    /**
     * Changes the details sent, keeping the others as they are.
     *
     * @param  array{title?: string, alt?: string|null, caption?: string|null, credit?: string|null}  $changes
     *
     * @return array<string, mixed> the media item as the API answers it
     */
    public function update(ApiCaller $caller, string $id, array $changes): array
    {
        $media = preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/i', $id) === 1 ? Media::query()->find($id) : null;

        if ($media === null) {
            throw ManageApiProblem::notFound(ManageApiWords::noMedia($id));
        }

        $this->changes->ready($caller);
        $was = $media->only(array_keys($changes));

        try {
            $media = app(UpdateMediaDetails::class)->execute(new UpdateMediaDetailsInput(
                mediaId: (string) $media->id,
                actorId: $caller->personId,
                title: array_key_exists('title', $changes) ? (string) $changes['title'] : $media->title,
                alt: array_key_exists('alt', $changes) ? $changes['alt'] : $media->alt,
                caption: array_key_exists('caption', $changes) ? $changes['caption'] : $media->caption,
                credit: array_key_exists('credit', $changes) ? $changes['credit'] : $media->credit,
                focalX: $media->focal_x,
                focalY: $media->focal_y,
            ));
        } catch (Throwable $refusal) {
            throw ManageApiProblem::fromRefusal($refusal);
        }

        $this->changes->made($caller, ChangeKind::MediaChanged, (string) $media->id, (string) $media->title, ['before' => $was, 'after' => $media->only(array_keys($changes))]);

        return self::shape($media);
    }

    /**
     * Returns the media item as the API answers it: its ID, details, type,
     * public address (null while an image's sizes are being made) and state.
     *
     * In the trash it says so and has no address.
     *
     * @return array{id: string, title: string, alt: string|null, caption: string|null, credit: string|null, mime_type: string, width: int|null, height: int|null, url: string|null, processing: string, trashed: bool}
     */
    public static function shape(Media $media): array
    {
        $url = $media->isImage()
            ? MediaUrls::largest(MediaCopies::forModel($media), (string) $media->id)
            : MediaDisks::public()->url($media->original_path);

        if ($url !== null && str_starts_with($url, '/')) {
            $url = rtrim(url('/'), '/').$url;
        }

        return [
            'id' => (string) $media->id,
            'title' => (string) $media->title,
            'alt' => $media->alt,
            'caption' => $media->caption,
            'credit' => $media->credit,
            'mime_type' => (string) $media->mime_type,
            'width' => $media->width,
            'height' => $media->height,
            'url' => $media->trashed() ? null : $url,
            'processing' => (string) $media->processing,
            'trashed' => $media->trashed(),
        ];
    }
}
