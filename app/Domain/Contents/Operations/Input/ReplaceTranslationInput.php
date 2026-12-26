<?php

/**
 * What ReplaceTranslation needs: the item, the version it has, the one that takes its place, and who asks.
 *
 * @package Teme
 * @since   4.9.3
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ReplaceTranslationInput implements OperationInput
{
    public function __construct(
        public string $contentId,
        public string $replacesId,
        public string $withId,
        private ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
