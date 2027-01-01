<?php

/**
 * Turns, flips and crops an image wherever it is used (issue 79), from its
 * original, which is kept: asking for none of them brings it back. The file
 * version rises, so its new copies never share an address with the old, which
 * are deleted once the new ones can be asked for.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations;

use App\Domain\Cache\PageTags;
use App\Domain\Hooks\Payloads;
use App\Domain\Media\Images\ImageEdits;
use App\Domain\Media\Jobs\DeleteMediaFiles;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\EditImageInput;
use App\Domain\Media\SvgCleaner;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Media\MediaUpdated;
use Teme\Contracts\Operations\OperationInput;

final class EditImage extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        /** @var EditImageInput $input */
        $user = User::find($input->actorId());

        if ($user === null || ! Gate::forUser($user)->allows('update', Media::withTrashed()->findOrFail($input->mediaId))) {
            throw new AuthorizationException('Not permitted to change this file.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var EditImageInput $input */
        $media = Media::withTrashed()->findOrFail($input->mediaId);

        if (! $media->isImage() || (int) $media->width < 1 || (int) $media->height < 1) {
            throw ValidationException::withMessages(['media' => __('Only a picture can be cropped, turned or flipped.')]);
        }

        if ($media->extension === SvgCleaner::EXTENSION) {
            throw ValidationException::withMessages(['media' => __('An SVG can’t be cropped, turned or flipped here. Change it in a drawing program, then replace the file.')]);
        }

        if ($media->trashed()) {
            throw ValidationException::withMessages(['media' => __('Restore this file before changing it.')]);
        }

        $part = ['required_with:crop', 'numeric', 'between:'.ImageEdits::LEAST.',1'];

        Validator::make(
            ['turn' => $input->turn, 'crop' => $input->crop, 'focal_x' => $input->focalX, 'focal_y' => $input->focalY],
            [
                'turn' => ['required', 'integer', 'between:0,3'],
                'crop' => ['nullable', 'array:x,y,w,h'],
                'crop.x' => ['required_with:crop', 'numeric', 'between:0,1'],
                'crop.y' => ['required_with:crop', 'numeric', 'between:0,1'],
                'crop.w' => $part,
                'crop.h' => $part,
                'focal_x' => ['required', 'integer', 'between:0,100'],
                'focal_y' => ['required', 'integer', 'between:0,100'],
            ],
        )->validate();
    }

    protected function perform(OperationInput $input): Media
    {
        /** @var EditImageInput $input */
        $media = Media::withTrashed()->lockForUpdate()->findOrFail($input->mediaId);
        $was = ImageEdits::stored($media->edits);
        $edits = new ImageEdits($input->turn, $input->flip, self::crop($input->crop), $was->width ?? (int) $media->width, $was->height ?? (int) $media->height);
        $next = $edits->isNone() ? null : $edits;

        // As it is already: the same file, so the same addresses. A moved focal point is UpdateMediaDetails' to save.
        if ($next?->toArray() === $was?->toArray()) {
            return $media;
        }

        $oldCopies = MediaCopies::onDemand() ? MediaCopies::pathsOf($media) : [];
        [, , $width, $height] = $edits->box();
        $version = $media->file_version + 1;

        $media->forceFill([
            'edits' => $next?->toArray(),
            'width' => $width,
            'height' => $height,
            'focal_x' => $input->focalX,
            'focal_y' => $input->focalY,
            'file_version' => $version,
            // On object storage the old copies serve until RecordMediaVariants has the new, and deletes them.
            'processing' => MediaCopies::onDemand() ? 'ready' : 'pending',
            ...(MediaCopies::onDemand() ? ['variants' => []] : []),
            'processing_error' => null,
            'colour' => null,
        ])->save();

        // Its size and addresses are in every page that draws it (I-263).
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::MEDIA, (string) $media->id, [PageTags::media((string) $media->id)]));

        if ($oldCopies !== []) {
            DeleteMediaFiles::dispatch(['public' => $oldCopies])->afterCommit();
        }

        MediaCopies::queueWarmUp($media->id, $version, $width, JobActor::of($input->actorId()));
        $this->notifyAfterCommit(MediaUpdated::class, fn (): MediaUpdated => new MediaUpdated(Payloads::media($media), $input->actorId()));

        return $media->refresh();
    }

    /**
     * The crop kept to what it can be: inside the picture, five decimals, and none for the whole of it.
     *
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    private static function crop(mixed $asked): ?array
    {
        if (! is_array($asked)) {
            return null;
        }

        $x = min(round((float) $asked['x'], 5), 1 - ImageEdits::LEAST);
        $y = min(round((float) $asked['y'], 5), 1 - ImageEdits::LEAST);
        $crop = ['x' => $x, 'y' => $y, 'w' => round(min((float) $asked['w'], 1 - $x), 5), 'h' => round(min((float) $asked['h'], 1 - $y), 5)];

        return $crop['w'] > 0.999 && $crop['h'] > 0.999 ? null : $crop;
    }
}
