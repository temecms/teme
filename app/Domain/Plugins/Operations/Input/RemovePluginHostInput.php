<?php

/**
 * What taking back the yes to a host asks for: the plugin's Composer name,
 * the host a record named, and who removes it.
 *
 * @package Teme
 * @since   2.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RemovePluginHostInput implements OperationInput
{
    public function __construct(
        public string $name,
        public string $host,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
