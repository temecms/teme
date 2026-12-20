<?php

/**
 * The setup move's token, the S3 details and the recovery key provided for
 * this request. The optional discovery is filled by the operation itself.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class FindSiteBackupsInput implements OperationInput
{
    /**
     * @param  array<string, string|null>  $source
     * @param  list<array<string, mixed>>  $backups
     */
    public function __construct(
        #[SensitiveParameter] public string $token,
        #[SensitiveParameter] public array $source,
        public array $backups = [],
    ) {}

    public function actorId(): ?string
    {
        return null;
    }
}
