<?php

/**
 * What ResumeStalledAddressRebuild needs: nothing. Only the operator's scheduler
 * runs it, so there is no actor.
 *
 * @package Teme
 * @since   1.24.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Addresses\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class ResumeStalledAddressRebuildInput implements OperationInput
{
    public function actorId(): ?string
    {
        return null;
    }
}
