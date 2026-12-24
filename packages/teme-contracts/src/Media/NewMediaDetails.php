<?php

/**
 * Asked as a file is added to the media library, with the words kept with it:
 * a listener returns the words to keep.
 *
 * @package Teme
 * @since   1.34.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Media;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Transform;

/**
 * Asked as a file is added to the media library, with the words kept with it:
 * a listener returns the MediaDetails to keep, such as a title made from the
 * file's name or a credit every picture carries. People can change them
 * afterwards. A listener that fails, or takes too long, is recorded and
 * skipped. Needs media.write.
 *
 * @since 1.34.0
 */
#[HookContract(capability: 'media.write')]
final readonly class NewMediaDetails implements Transform
{
    /**
     * @param  string  $filename  the name it was sent with
     * @param  string  $kind  what kind of file it is: image, video, audio or document
     * @param  MediaDetails  $details  the words as Teme would keep them: a title from the file's name, and nothing else
     * @param  string|null  $actorId  the account ID of the person who did it, or null when no signed-in person did
     *
     * @since 1.34.0
     */
    public function __construct(
        public string $filename,
        public string $kind,
        public MediaDetails $details,
        public ?string $actorId = null,
    ) {}

    /** @since 1.34.0 */
    public static function valueType(): string
    {
        return MediaDetails::class;
    }

    /** @since 1.34.0 */
    public function value(): mixed
    {
        return $this->details;
    }
}
