<?php

/**
 * Starts the backup and site role chosen by the holder of the move token.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class StartSiteMoveInput implements OperationInput
{
    public function __construct(
        #[SensitiveParameter] public string $token,
        public string $backup,
        public bool $asCopy,
    ) {}

    public function actorId(): ?string
    {
        return null;
    }
}
