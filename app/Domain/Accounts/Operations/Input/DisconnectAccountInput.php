<?php

/**
 * The account to disconnect and who asks.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class DisconnectAccountInput implements OperationInput
{
    public function __construct(
        public string $accountId,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
