<?php

/**
 * Input for PlacePluginInMenu: the plugin, by its Composer name, and whether
 * everyone who may use it has it in their menu.
 *
 * @package Teme
 * @since   4.3.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class PlacePluginInMenuInput implements OperationInput
{
    public function __construct(
        public string $name,
        public bool $forEveryone,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
