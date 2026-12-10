<?php

/**
 * What the callback of a sign-in hands ConnectAccount: the code and state the service sent back, and what the session was waiting for.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations\Input;

use App\Domain\Accounts\AccountExchange;
use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class ConnectAccountInput implements OperationInput
{
    /**
     * @param  array{state: string, provider: string, server: string|null, verifier: string|null, reconnect: string|null, at: int}|null  $pending
     * @param  AccountExchange|null  $exchange  set by the Operation itself, once the service has answered
     */
    public function __construct(
        #[SensitiveParameter] public ?string $code,
        public ?string $state,
        public ?array $pending,
        public string $redirectUri,
        public ?string $actorId,
        public ?AccountExchange $exchange = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    public function withExchange(AccountExchange $exchange): self
    {
        return new self($this->code, $this->state, $this->pending, $this->redirectUri, $this->actorId, $exchange);
    }
}
