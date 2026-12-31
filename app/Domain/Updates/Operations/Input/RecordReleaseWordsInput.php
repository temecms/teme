<?php

/**
 * A newer release's file with what it says of itself, as downloaded, or null when it couldn't be.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RecordReleaseWordsInput implements OperationInput
{
    public function __construct(
        public string $version,
        public ?string $contents,
        private ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
