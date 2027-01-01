<?php

/**
 * What EditImage needs: which image, how it is turned, flipped and cropped
 * from its original (not from how it is now), and its focal point in the
 * picture that makes.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class EditImageInput implements OperationInput
{
    /**
     * @param  mixed  $crop  x, y, w and h in parts of the turned picture, or null for all of it; as it was sent
     */
    public function __construct(
        public string $mediaId,
        public ?string $actorId,
        public int $turn,
        public bool $flip,
        public mixed $crop,
        public int $focalX,
        public int $focalY,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
