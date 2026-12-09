<?php

/**
 * The input to ResumeMediaRegeneration: the stopped run, and who carries it on.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ResumeMediaRegenerationInput implements OperationInput
{
    public function __construct(public string $runId, public ?string $actorId = null) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
