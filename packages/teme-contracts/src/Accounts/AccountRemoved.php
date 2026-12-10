<?php

/**
 * An account was disconnected.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Accounts;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Notification;

/**
 * An account was disconnected and can't be used any more. Sent after the
 * change is saved. Carries the provider and the opaque id only, so a plugin
 * that doesn't use the provider ignores it. Needs accounts.use.
 *
 * @since 1.23.0
 */
#[HookContract(capability: 'accounts.use')]
final readonly class AccountRemoved implements Notification
{
    /**
     * @param  string  $provider  the provider's key
     * @param  string  $accountId  the account's opaque id
     *
     * @since 1.23.0
     */
    public function __construct(
        public string $provider,
        public string $accountId,
    ) {}
}
