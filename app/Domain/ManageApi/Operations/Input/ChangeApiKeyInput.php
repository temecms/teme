<?php

/**
 * What ChangeApiKey takes: a token or a connected app, and what it may do from now on.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ChangeApiKeyInput implements OperationInput
{
    /**
     * @param  list<string>  $abilities  values of ApiAbility
     */
    public function __construct(
        public string $keyId,
        public array $abilities,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
