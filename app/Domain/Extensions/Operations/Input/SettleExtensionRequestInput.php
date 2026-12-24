<?php

/**
 * Settling one finished plugin or theme request, as the operator.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class SettleExtensionRequestInput implements OperationInput
{
    public function __construct(public string $requestId) {}

    public function actorId(): ?string
    {
        return null;
    }
}
