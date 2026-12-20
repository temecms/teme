<?php

/**
 * The operator's request to clear expired setup move files.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class PruneSiteMovesInput implements OperationInput
{
    public function actorId(): ?string
    {
        return null;
    }
}
