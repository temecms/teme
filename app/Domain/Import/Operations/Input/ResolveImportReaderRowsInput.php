<?php

/**
 * What ResolveImportReaderRows needs: the file whose rows hold source IDs,
 * the site and reader those IDs were assigned for, an optional keyset to
 * resume from, an optional deadline, and who asks.
 *
 * @package Teme
 * @since   1.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations\Input;

use Carbon\CarbonImmutable;
use Teme\Contracts\Operations\OperationInput;

final readonly class ResolveImportReaderRowsInput implements OperationInput
{
    public function __construct(
        public string $fileId,
        public string $siteAddress,
        public string $reader,
        public ?string $actorId = null,
        public ?string $afterList = null,
        public ?int $afterObjectId = null,
        public ?CarbonImmutable $deadline = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
