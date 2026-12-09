<?php

/**
 * What a plugin may know of one connected account: an opaque id, its label and handle, and its state. Never a token.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Accounts;

/**
 * One connected account as a plugin sees it. The id is opaque and only means
 * something to ConnectedAccounts; the access keys are never part of it.
 *
 * @since next
 */
final readonly class AccountRef
{
    /** The account works. @since next */
    public const string CONNECTED = 'connected';

    /** The person must sign in to the service again before it works. @since next */
    public const string RECONNECT = 'reconnect';

    /** The account was disconnected. @since next */
    public const string REVOKED = 'revoked';

    /**
     * @param  string  $id  opaque; pass it back to ConnectedAccounts::send()
     * @param  string  $provider  the provider's key, such as mastodon
     * @param  string  $label  the account's name, such as Garden City Ledger
     * @param  string  $handle  the account's handle, such as @gardencityledger@mastodon.social
     * @param  string  $state  CONNECTED, RECONNECT or REVOKED
     *
     * @since next
     */
    public function __construct(
        public string $id,
        public string $provider,
        public string $label,
        public string $handle,
        public string $state,
    ) {}
}
