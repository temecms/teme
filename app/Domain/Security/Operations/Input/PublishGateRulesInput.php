<?php

/**
 * Input: a security plugin's new rule set, and who publishes it from where.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Operations\Input;

use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Security\GateRuleSet;

final readonly class PublishGateRulesInput implements OperationInput
{
    /**
     * @param  string  $plugin  the plugin's code
     * @param  string|null  $address  the address of the request publishing it, when one does
     * @param  string|null  $country  that request's country, as the gate reads it
     * @param  string  $agent  that request's user agent
     */
    public function __construct(
        public string $plugin,
        public GateRuleSet $rules,
        public ?string $address = null,
        public ?string $country = null,
        public string $agent = '',
        public ?string $actorId = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
