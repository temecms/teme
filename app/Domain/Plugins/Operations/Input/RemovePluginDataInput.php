<?php

/**
 * Removing a plugin's tables: its Composer name, and whether its own values
 * on items go too (issue 856), which are kept unless asked. A null actor is
 * the operator at the server's shell.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RemovePluginDataInput implements OperationInput
{
    public function __construct(
        public string $name,
        public ?string $actorId,
        public bool $deleteValues = false,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
