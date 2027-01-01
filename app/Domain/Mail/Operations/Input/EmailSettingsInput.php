<?php

/**
 * What is on Settings › Email now, to be saved or tried: its values, a newly
 * typed password or null for the one kept, and who sends it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class EmailSettingsInput implements OperationInput
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(
        public array $values,
        #[SensitiveParameter]
        public ?string $password,
        public int $expectedVersion,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }

    public function value(string $key): string
    {
        return is_scalar($this->values[$key] ?? null) ? trim((string) $this->values[$key]) : '';
    }
}
