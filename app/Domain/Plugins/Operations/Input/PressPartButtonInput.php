<?php

/**
 * Input for PressPartButton: the plugin, its area's page, which of the page's
 * buttons was pressed and what it carries, and the person who pressed it.
 *
 * @package Teme
 * @since   4.3.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class PressPartButtonInput implements OperationInput
{
    public function __construct(
        public string $code,
        public string $page,
        public string $action,
        public string $value,
        public string $actorId,
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}
