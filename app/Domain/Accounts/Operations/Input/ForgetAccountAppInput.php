<?php

/**
 * Which registration to forget: the provider and the server.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ForgetAccountAppInput implements OperationInput
{
    /**
     * @param  bool  $unknown  whether the server said it doesn't know the app, so it is forgotten even if an account used it
     */
    public function __construct(
        public string $provider,
        public string $server,
        public ?string $actorId,
        public bool $unknown = false,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
