<?php

/**
 * Which library file an item of a plugin’s media source became.
 *
 * @package Teme
 * @since   2.8.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RecordMediaSourceItemInput implements OperationInput
{
    public function __construct(
        public string $mediaId,
        public string $plugin,
        public string $source,
        public string $itemId,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
