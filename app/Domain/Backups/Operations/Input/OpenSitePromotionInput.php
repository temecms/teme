<?php

/**
 * The administrator's fresh password for replacing this copy with the real site.
 *
 * @package Teme
 * @since   2.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Backups\Operations\Input;

use SensitiveParameter;
use Teme\Contracts\Operations\OperationInput;

final readonly class OpenSitePromotionInput implements OperationInput
{
    public function __construct(public string $actor, #[SensitiveParameter] public string $password) {}

    public function actorId(): string
    {
        return $this->actor;
    }
}
