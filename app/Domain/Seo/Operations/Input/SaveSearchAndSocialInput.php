<?php

/**
 * What a save of Settings › Search and social brings: the values, and the
 * home page's words in the site's other languages.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Seo\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class SaveSearchAndSocialInput implements OperationInput
{
    /**
     * @param  array<string, mixed>  $values  the settings, by key
     * @param  array<string, array<string, string>>  $words  language tag => setting => its value there ('' falls back)
     */
    public function __construct(
        public array $values,
        public array $words,
        public int $expectedVersion,
        public ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
