<?php

/**
 * What AskForNextRestoredExtension needs: nothing but the operator, who is the installer.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class AskForNextRestoredExtensionInput implements OperationInput
{
    public function actorId(): ?string
    {
        return null;
    }
}
