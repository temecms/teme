<?php

/**
 * What SavePluginStage needs: the plugin's code, the stage, and who the
 * plugin was working for.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Content\EditorialStage;
use Teme\Contracts\Operations\OperationInput;

final readonly class SavePluginStageInput implements OperationInput
{
    public function __construct(
        public string $plugin,
        public EditorialStage $stage,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
