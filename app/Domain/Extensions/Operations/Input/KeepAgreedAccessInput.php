<?php

/**
 * What KeepAgreedAccess needs: the request that was agreed to, and what the
 * new version asks for, or no manifest to take back what was kept.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use App\Domain\Extensions\Sources\ExtensionRequest;
use App\Domain\Plugins\Manifest;
use Teme\Contracts\Operations\OperationInput;

final readonly class KeepAgreedAccessInput implements OperationInput
{
    public function __construct(
        public ExtensionRequest $request,
        public ?Manifest $manifest,
    ) {}

    public function actorId(): ?string
    {
        return null;
    }
}
