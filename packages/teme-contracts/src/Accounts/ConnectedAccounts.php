<?php

/**
 * The door a plugin granted accounts.use reaches the site's connected accounts through.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Accounts;

use Teme\Contracts\Http\HostRefused;
use Teme\Contracts\Http\RequestFailed;

/**
 * Lists the accounts of the providers the plugin declared in
 * `contributes.accounts`, and sends requests as one of them. Teme keeps every
 * access key and signs each request; the plugin never sees one. A request
 * that the service answers with 401 is tried once more after Teme renews the
 * key; if that fails the account is marked as needing sign-in again.
 *
 * @since 1.23.0
 */
interface ConnectedAccounts
{
    /**
     * The accounts of one provider, working or not, never a disconnected one.
     *
     * @return list<AccountRef>
     *
     * @throws AccountRefused when the plugin didn't declare the provider
     *
     * @since 1.23.0
     */
    public function list(string $provider): array;

    /**
     * Sends a request as the account and returns the service's answer.
     *
     * @throws AccountRefused when the account is unknown, isn't of a provider the plugin declared, is disconnected, or needs its person to sign in again
     * @throws HostRefused when the account's address may not be reached
     * @throws RequestFailed when the service gives no answer
     *
     * @since 1.23.0
     */
    public function send(string $accountId, OutboundRequest $request): OutboundAnswer;
}
