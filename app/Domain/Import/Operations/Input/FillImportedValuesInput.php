<?php

/**
 * A plugin's own values for an item an import brought.
 *
 * @package Teme
 * @since   2.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class FillImportedValuesInput implements OperationInput
{
    /**
     * @param  string  $code  the plugin whose values they are
     * @param  array<string, mixed>  $own  by the keys the plugin declared
     */
    public function __construct(
        public string $contentId,
        public string $code,
        public array $own,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
