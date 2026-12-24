<?php

/**
 * Uninstalling a plugin from the Plugins screen, with or without its data.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class TakePluginOutInput implements OperationInput
{
    public function __construct(
        public string $name,
        public bool $deleteData,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
