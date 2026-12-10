<?php

/**
 * Which account's keys to renew, and on whose behalf: the operator's schedule, or a plugin whose request the service refused.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations\Input;

use App\Domain\Accounts\AccountExchange;
use Teme\Contracts\Operations\OperationInput;

final readonly class RenewAccountTokensInput implements OperationInput
{
    /**
     * @param  string|null  $pluginCode  the plugin whose request the service refused with 401; null for the operator's schedule
     * @param  bool  $rejected  whether the service has just refused the current key
     * @param  bool  $refusedAfterRenewal  whether it refused the new key too, so renewing again can't help
     * @param  string|null  $keyAtStart  the key held when the Operation began, set by the Operation itself
     * @param  AccountExchange|null  $renewed  the new keys, set by the Operation itself
     * @param  string|null  $outcome  what asking the service gave, set by the Operation itself: renewed, refused or unreachable
     */
    public function __construct(
        public string $accountId,
        public ?string $pluginCode = null,
        public bool $rejected = false,
        public bool $refusedAfterRenewal = false,
        public ?string $keyAtStart = null,
        public ?AccountExchange $renewed = null,
        public ?string $outcome = null,
    ) {}

    public function actorId(): ?string
    {
        return null;
    }

    public function withAnswer(string $outcome, ?string $keyAtStart, ?AccountExchange $renewed): self
    {
        return new self($this->accountId, $this->pluginCode, $this->rejected, $this->refusedAfterRenewal, $keyAtStart, $renewed, $outcome);
    }
}
