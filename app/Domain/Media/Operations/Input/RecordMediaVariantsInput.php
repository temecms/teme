<?php

/**
 * A processing result for one file version of an image: the variants made
 * with a given set, or the error that stopped them.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RecordMediaVariantsInput implements OperationInput
{
    /**
     * @param  array<string, array{path: string, width: int, height: int, bytes: int}>|null  $variants
     * @param  ?string  $usedBy  the item whose use of the image lets the actor record its variants (I-855)
     * @param  bool  $merge  add these copies to the ones recorded, instead of replacing the whole map; a copy made on request records only itself (issue 1012)
     * @param  ?string  $colour  the picture's main colour, #rrggbb, or empty when it has none to give; null leaves the one recorded (issue 1215)
     */
    public function __construct(
        public string $mediaId,
        public int $fileVersion,
        public int $variantSet,
        public ?array $variants,
        public ?string $error,
        public ?string $actorId,
        public ?string $usedBy = null,
        public bool $merge = false,
        public ?string $colour = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
