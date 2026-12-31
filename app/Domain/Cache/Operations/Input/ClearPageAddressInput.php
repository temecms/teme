<?php

/**
 * What ClearPageAddress needs: the address as someone typed it, and who asked.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ClearPageAddressInput implements OperationInput
{
    /**
     * @param  string  $address  a path starting `/`, or the page's whole address on this site
     */
    public function __construct(public string $address, public ?string $actorId = null) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
