<?php

/**
 * The input to GenerateSettingSecret: the settings group, the secret's key,
 * and the person generating it.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Settings\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

/**
 * One secret to generate, in a settings group, for the person who asks.
 *
 * @since 1.11.0
 */
final readonly class GenerateSettingSecretInput implements OperationInput
{
    public function __construct(
        public string $group,
        public string $key,
        public ?string $actorId,
    ) {}

    /** @since 1.11.0 */
    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
