<?php

/**
 * A file is about to be added to the media library: a listener may refuse it.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

use Teme\Contracts\Hooks\Gate;
use Teme\Contracts\Hooks\HookContract;

/**
 * A file is about to be added to the media library, after Teme has checked
 * what it is: a listener that answers with a Veto stops it, and its reason is
 * shown to the person. Asked for an upload and for a file a plugin or an
 * address brings in, never during an import run. A listener that fails, or
 * takes too long, lets it through and is recorded as a fault. Needs
 * media.read.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'media.read')]
final readonly class BeforeUpload implements Gate
{
    /**
     * @param  string  $filename  the name it was sent with
     * @param  string  $kind  what kind of file it is: image, video, audio or document
     * @param  string  $mimeType  its MIME type, read from the file and not from its name
     * @param  int  $sizeBytes  its size in bytes
     * @param  int|null  $width  its width in pixels, or null when it has none
     * @param  int|null  $height  its height in pixels, or null when it has none
     * @param  string|null  $actorId  the account ID of the person who did it, or null when no signed-in person did
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $filename,
        public string $kind,
        public string $mimeType,
        public int $sizeBytes,
        public ?int $width,
        public ?int $height,
        public ?string $actorId = null,
    ) {}
}
