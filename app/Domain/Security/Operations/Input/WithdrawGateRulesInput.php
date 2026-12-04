<?php

/**
 * Input: the security plugin whose rule set is removed.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class WithdrawGateRulesInput implements OperationInput
{
    /**
     * @param  string  $plugin  the plugin's code
     */
    public function __construct(
        public string $plugin,
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
