<?php

/**
 * Starts converting every imported block of one kind and name with one plugin.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ConvertImportedBlocksInput implements OperationInput
{
    /**
     * @param  string  $plugin  the code of the plugin that takes the blocks over
     * @param  string  $kind  block or shortcode
     */
    public function __construct(
        public string $plugin,
        public string $kind,
        public string $name,
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
