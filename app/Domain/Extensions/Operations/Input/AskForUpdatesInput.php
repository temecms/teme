<?php

/**
 * Asking to update several installed plugins or themes, one after another. A
 * version given goes with its package's name; the newest that fits otherwise.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use App\Domain\Extensions\ExtensionKind;
use Teme\Contracts\Operations\OperationInput;

final readonly class AskForUpdatesInput implements OperationInput
{
    /**
     * @param  array<string, string>  $versions  the constraint for each package, by its name
     */
    public function __construct(
        public ExtensionKind $kind,
        public array $versions,
        private ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
