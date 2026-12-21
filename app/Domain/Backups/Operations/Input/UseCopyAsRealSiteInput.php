<?php

/**
 * The administrator's fresh password for using this copy as the real site, as it is.
 *
 * @package Teme
 * @since   2.0.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class UseCopyAsRealSiteInput implements OperationInput
{
    public function __construct(public string $actor, #[SensitiveParameter] public string $password) {}

    public function actorId(): string
    {
        return $this->actor;
    }
}
