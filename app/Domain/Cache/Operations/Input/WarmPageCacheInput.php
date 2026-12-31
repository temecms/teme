<?php

/**
 * What WarmPageCache needs: who asked for it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class WarmPageCacheInput implements OperationInput
{
    public function __construct(public ?string $actorId = null) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
