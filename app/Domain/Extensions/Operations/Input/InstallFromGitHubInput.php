<?php

/**
 * Asking to install the plugin or theme at an address on GitHub.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use App\Domain\Extensions\ExtensionKind;
use Teme\Contracts\Operations\OperationInput;

final readonly class InstallFromGitHubInput implements OperationInput
{
    public function __construct(
        public ExtensionKind $kind,
        public string $address,
        public string $package,
        public string $constraint,
        private ?string $actorId,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
