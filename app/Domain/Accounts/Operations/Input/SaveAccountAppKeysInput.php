<?php

/**
 * The provider's app keys: the client id, and the secret when it is changed.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class SaveAccountAppKeysInput implements OperationInput
{
    /**
     * @param  string|null  $clientSecret  null keeps the secret kept; an empty string removes it
     */
    public function __construct(
        public string $provider,
        public string $clientId,
        #[SensitiveParameter] public ?string $clientSecret,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
