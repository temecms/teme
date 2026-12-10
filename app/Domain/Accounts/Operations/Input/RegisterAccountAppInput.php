<?php

/**
 * Where Teme's app is to be registered: the provider and the server, and the
 * app's name, redirect address and website as the service shows them.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class RegisterAccountAppInput implements OperationInput
{
    /**
     * @param  bool  $found  whether the server already has the app, set by the Operation itself
     * @param  array{client_id: string, client_secret: string}|null  $made  what the service gave, set by the Operation itself
     */
    public function __construct(
        public string $provider,
        public ?string $server,
        public string $clientName,
        public string $redirectUri,
        public string $website,
        public ?string $actorId,
        public bool $found = false,
        #[SensitiveParameter] public ?array $made = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    /**
     * @param  array{client_id: string, client_secret: string}|null  $made
     */
    public function withAnswer(bool $found, ?array $made): self
    {
        return new self($this->provider, $this->server, $this->clientName, $this->redirectUri, $this->website, $this->actorId, $found, $made);
    }
}
