<?php

/**
 * What RemovePluginStage needs: the plugin's code, the stage's key, where its
 * drafts go, and who the plugin was working for.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RemovePluginStageInput implements OperationInput
{
    /**
     * @param  string|null  $draftsTo  the key of another of its stages, or null for plain drafts
     */
    public function __construct(
        public string $plugin,
        public string $key,
        public ?string $draftsTo,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
