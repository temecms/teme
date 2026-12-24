<?php

/**
 * Disabling a plugin, by its Composer name. A null actor is the operator at
 * the server's shell.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class DisablePluginInput implements OperationInput
{
    public function __construct(
        public string $name,
        public ?string $actorId,
        /** Turned off with every other plugin at once. */
        public bool $withAll = false,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
