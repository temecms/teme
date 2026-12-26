<?php

/**
 * What DismissFailedRequest needs: the request, and who closes its notice, or null for the operator.
 *
 * @package Teme
 * @since   4.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class DismissFailedRequestInput implements OperationInput
{
    public function __construct(
        public string $requestId,
        private ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
