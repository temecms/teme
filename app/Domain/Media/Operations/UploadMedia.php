<?php

/**
 * Stores an uploaded file and creates its media item. Anyone who may upload
 * can do it, and the operator from the command line. The file is checked by
 * its content, and records the item it was uploaded for when its uploader
 * may edit it (I-553); an image's variants are made afterwards, on the queue.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations;

use App\Domain\Contents\Models\Content;
use App\Domain\Hooks\AskPlugins;
use App\Domain\Hooks\Payloads;
use App\Domain\Import\ImportMode;
use App\Domain\Media\Exceptions\DuplicateMediaException;
use App\Domain\Media\FileInspector;
use App\Domain\Media\InspectedFile;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaCounts;
use App\Domain\Media\MediaDisks;
use App\Domain\Media\MediaState;
use App\Domain\Media\MediaVariants;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\UploadMediaInput;
use App\Domain\Media\StorageKeys;
use App\Domain\Media\WordsFromName;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\Operator;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Media\BeforeUpload;
use Teme\Contracts\Media\MediaDetails;
use Teme\Contracts\Media\MediaStored;
use Teme\Contracts\Media\NewMediaDetails;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Settings\SettingsReader;
use Throwable;

final class UploadMedia extends BaseOperation
{
    /** A content item's ID: 26 lower-case letters and digits (I-418). */
    private const string ITEM = '/^[0-9a-hjkmnp-tv-z]{26}$/';

    public function __construct(
        private readonly FileInspector $inspector,
        private readonly SettingsReader $settings,
    ) {}

    protected function authorize(OperationInput $input): void
    {
        if ($input->actorId() === null) {
            if (Operator::isPresent()) {
                return;
            }

            throw new AuthorizationException('Not permitted to upload files.');
        }

        if (! User::find($input->actorId())?->can('media.upload')) {
            throw new AuthorizationException('Not permitted to upload files.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var UploadMediaInput $input */
        $file = $this->inspect($input);

        if (! $input->allowDuplicate) {
            $existing = Media::query()->where('sha256', $file->sha256)->value('id');

            if ($existing !== null) {
                throw new DuplicateMediaException((string) $existing);
            }
        }

        $plugins = app(AskPlugins::class);

        if (! $plugins->wants(BeforeUpload::class) || app(ImportMode::class)->active()) {
            return;
        }

        $reason = $plugins->refusal(new BeforeUpload(
            $input->originalFilename, $file->kind, $file->mimeType, $file->sizeBytes, $file->width, $file->height, $input->actorId(),
        ));

        if ($reason !== null) {
            throw ValidationException::withMessages(['file' => $reason]);
        }
    }

    protected function perform(OperationInput $input): Media
    {
        /** @var UploadMediaInput $input */
        $file = $this->inspect($input);
        $id = (string) Str::ulid();
        $name = StorageKeys::name($input->originalFilename);
        $path = StorageKeys::original($id, 1, $name, $file->extension);
        $disk = MediaDisks::forOriginal($file->kind);

        $stream = $file->open($input->path);
        $disk->writeStream($path, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        try {
            $title = trim(pathinfo($input->originalFilename, PATHINFO_FILENAME));
            $words = $this->words($input, $file->kind, mb_substr($title === '' ? $name : $title, 0, 255));
            $uploadedFor = $this->uploadedFor($input);

            $media = Media::create([
                'id' => $id,
                'kind' => $file->kind,
                'mime_type' => $file->mimeType,
                'extension' => $file->extension,
                'original_filename' => mb_substr($input->originalFilename, 0, 255),
                'name' => $name,
                'original_path' => $path,
                'file_version' => 1,
                'size_bytes' => $file->sizeBytes,
                'sha256' => $file->sha256,
                'width' => $file->width,
                'height' => $file->height,
                'animated' => $file->animated,
                ...$words,
                'variants' => [],
                'variant_set' => $file->kind === 'image' && ! MediaCopies::onDemand() ? 0 : MediaVariants::SET,
                // A copy is made when first asked for, so an image is ready at once; on object storage it waits for the queue.
                'processing' => $file->kind === 'image' && ! MediaCopies::onDemand() ? 'pending' : 'ready',
                'uploaded_by' => $input->actorId() === null ? null : (int) $input->actorId(),
                'source_url' => $input->sourceUrl,
                'uploaded_for' => $uploadedFor,
            ]);

            MediaCounts::apply(null, MediaState::of($media));
        } catch (Throwable $exception) {
            // The row never existed, so neither may the file.
            $disk->delete($path);

            throw $exception;
        }

        if ($media->isImage()) {
            MediaCopies::queueWarmUp($media->id, 1, (int) $media->width, JobActor::of($input->actorId()), $input->warm);
        }

        // focal_x and focal_y are not in the create() payload above — they
        // come from the migration's column default — so the in-memory model
        // has them null until refreshed (the same trap as CreateTerm, B-065).
        $media->refresh();
        $actorId = $input->actorId();
        $this->notifyAfterCommit(MediaStored::class, fn (): MediaStored => new MediaStored(Payloads::media($media), false, $actorId));

        return $media;
    }

    /**
     * The words kept with the new file: a title from its name and, where the
     * site asks for it, a picture's title made readable and its alt text
     * started with the same words (issue 590), as plugins listening for
     * NewMediaDetails leave them. An import brings its own.
     *
     * @return array{title: string, alt?: string|null, caption?: string|null, credit?: string|null}
     */
    private function words(UploadMediaInput $input, string $kind, string $title): array
    {
        if (app(ImportMode::class)->active()) {
            return ['title' => $title];
        }

        $said = $kind === 'image' && $this->settings->bool('media', 'words_from_name') ? WordsFromName::of($input->originalFilename) : null;
        $words = $said === null ? ['title' => $title] : ['title' => mb_substr($said, 0, 255), 'alt' => mb_substr($said, 0, 1000)];
        $plugins = app(AskPlugins::class);

        if (! $plugins->wants(NewMediaDetails::class)) {
            return $words;
        }

        $title = $words['title'];
        /** @var MediaDetails $given */
        $given = $plugins->changed(new NewMediaDetails($input->originalFilename, $kind, new MediaDetails($title, $words['alt'] ?? ''), $input->actorId()));
        $clean = fn (string $words, int $most): ?string => trim($words) === '' ? null : mb_substr(trim($words), 0, $most);

        return [
            'title' => $clean($given->title, 255) ?? $title,
            'alt' => $clean($given->alt, 1000),
            // As long as a caption may be anywhere else (issue 1609).
            'caption' => $clean($given->caption, 2000),
            'credit' => $clean($given->credit, 255),
        ];
    }

    /**
     * The item the upload was made for, when it names one its uploader may
     * edit, or, for the operator at the server's shell, any item; otherwise
     * none, and the file uploads all the same. The item is read under a share
     * lock, taken just before the row's insert, so deleting it waits for this
     * upload and then forgets it through the foreign key, never failing it (I-553).
     */
    private function uploadedFor(UploadMediaInput $input): ?string
    {
        if ($input->uploadedFor === null || preg_match(self::ITEM, $input->uploadedFor) !== 1) {
            return null;
        }

        // Content leaves out items in the trash: a file is never uploaded for one.
        $item = Content::query()->whereKey($input->uploadedFor)->sharedLock()->first();

        if ($item === null) {
            return null;
        }

        if ($input->actorId() === null) {
            return (string) $item->id;
        }

        $user = User::find($input->actorId());

        return $user !== null && Gate::forUser($user)->allows('update', $item) ? (string) $item->id : null;
    }

    private function inspect(UploadMediaInput $input): InspectedFile
    {
        return $this->inspector->inspect(
            $input->path,
            $input->originalFilename,
            $this->settings->int('media', 'max_upload_mb') * 1024 * 1024,
            $this->settings->int('media', 'max_megapixels') * 1_000_000,
        );
    }
}
