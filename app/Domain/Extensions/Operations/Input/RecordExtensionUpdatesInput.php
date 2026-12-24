<?php

/**
 * The newer versions found in one look, or why it couldn't look. By the
 * installer, as the operator.
 *
 * @package Teme
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use Carbon\CarbonImmutable;
use Teme\Contracts\Operations\OperationInput;

final readonly class RecordExtensionUpdatesInput implements OperationInput
{
    /**
     * @param  list<array{package: string, kind: string, installed: string, latest: string, released_at: ?string, notes: ?string, blocked: ?string, core: string}>|null  $updates  null when it couldn't look
     */
    public function __construct(
        public ?array $updates,
        public ?string $error,
        public CarbonImmutable $at,
    ) {}

    public function actorId(): ?string
    {
        return null;
    }
}
