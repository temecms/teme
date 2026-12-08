<?php

/**
 * What ApplyImportedStages needs: the plugin whose `imports.statuses` to apply, and who asks.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ApplyImportedStagesInput implements OperationInput
{
    public function __construct(
        public string $code,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
