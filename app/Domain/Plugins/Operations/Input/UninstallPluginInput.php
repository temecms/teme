<?php

/**
 * Uninstalling a plugin from Teme's records: its Composer name. Only the
 * operator at the server's shell does it, so there is no actor.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class UninstallPluginInput implements OperationInput
{
    public function __construct(public string $name) {}

    public function actorId(): ?string
    {
        return null;
    }
}
