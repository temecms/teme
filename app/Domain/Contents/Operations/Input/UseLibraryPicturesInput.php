<?php

/**
 * What UseLibraryPictures needs: the item, the library's copy of each
 * outside picture by the address it was at, and who brought them.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class UseLibraryPicturesInput implements OperationInput
{
    /**
     * @param  array<string, string>  $library  media IDs by address
     */
    public function __construct(
        public string $contentId,
        public array $library,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
