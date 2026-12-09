<?php

/**
 * Carries a stopped conversion run on from where it stopped.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ResumeImportedBlockConversionInput implements OperationInput
{
    public function __construct(public string $runId, public ?string $actorId = null) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
