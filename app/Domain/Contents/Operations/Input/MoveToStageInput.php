<?php

/**
 * What MoveToStage needs: the draft, the stage to move it to, and who moves it.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class MoveToStageInput implements OperationInput
{
    /**
     * @param  string|null  $stage  the stage as `{plugin code}:{key}`, or null for a plain draft
     */
    public function __construct(
        public string $contentId,
        public ?string $stage,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
