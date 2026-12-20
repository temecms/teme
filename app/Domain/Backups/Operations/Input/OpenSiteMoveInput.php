<?php

/**
 * The code a site's operator gives to open a move on an empty server.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class OpenSiteMoveInput implements OperationInput
{
    public function __construct(#[SensitiveParameter] public string $code) {}

    public function actorId(): ?string
    {
        return null;
    }
}
