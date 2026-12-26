<?php

/**
 * What RequestSiteCopy needs: who asks, and whether the copy leaves the pictures and everything but the writing out.
 *
 * @package Teme
 * @since   4.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Export\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RequestSiteCopyInput implements OperationInput
{
    public function __construct(
        public bool $writingOnly,
        public string $actorId,
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}
