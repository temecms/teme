<?php

/**
 * Putting the plugins' parts of one place in a new order, for everyone. A null
 * actor is the operator at the server's shell.
 *
 * @package Teme
 * @since   2.14.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class OrderPluginPartsInput implements OperationInput
{
    /**
     * @param  list<string>  $parts  the parts as they should stand, each `code:id`; others of the place keep their positions
     */
    public function __construct(
        public string $place,
        public array $parts,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
