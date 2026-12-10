<?php

/**
 * The door a plugin granted accounts.use is given: the accounts of the
 * providers it declared, as opaque references, and a way to send a request
 * as one of them. Teme keeps and signs with every key; nothing here returns
 * one.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Accounts\AccountSender;
use App\Domain\Accounts\Models\ConnectedAccount;
use Teme\Contracts\Accounts\AccountRef;
use Teme\Contracts\Accounts\AccountRefused;
use Teme\Contracts\Accounts\ConnectedAccounts;
use Teme\Contracts\Accounts\OutboundAnswer;
use Teme\Contracts\Accounts\OutboundRequest;

final readonly class PluginConnectedAccounts implements ConnectedAccounts
{
    /**
     * @param  string  $code  the plugin's code
     * @param  list<string>  $providers  the providers it declared in contributes.accounts
     */
    public function __construct(private string $code, private array $providers, private AccountSender $sender) {}

    public function list(string $provider): array
    {
        if (! in_array($provider, $this->providers, true)) {
            throw new AccountRefused('The plugin didn’t declare that provider in contributes.accounts.');
        }

        return ConnectedAccount::query()
            ->where('provider', $provider)
            ->where('state', '!=', ConnectedAccount::REVOKED)
            ->orderBy('connected_at')
            ->orderBy('id')
            ->limit(200)
            ->get(['id', 'provider', 'label', 'handle', 'state'])
            ->map(fn (ConnectedAccount $account): AccountRef => new AccountRef($account->id, $account->provider, $account->label, $account->handle, $account->state))
            ->all();
    }

    public function send(string $accountId, OutboundRequest $request): OutboundAnswer
    {
        $account = ConnectedAccount::query()->find($accountId);

        if ($account === null || ! in_array($account->provider, $this->providers, true)) {
            throw new AccountRefused('There is no such account for this plugin.');
        }

        if ($account->state === ConnectedAccount::REVOKED) {
            throw new AccountRefused('The account was disconnected.');
        }

        if ($account->state === ConnectedAccount::RECONNECT) {
            throw new AccountRefused('The account needs its person to sign in again.');
        }

        return $this->sender->send($this->code, $account, $request);
    }
}
