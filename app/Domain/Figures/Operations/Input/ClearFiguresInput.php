<?php

/**
 * What clearing the figures cache is told: the plugin whose numbers go.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ClearFiguresInput implements OperationInput
{
    /**
     * @param  string  $plugin  the plugin's code
     */
    public function __construct(
        public string $plugin,
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
