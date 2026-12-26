<?php

/**
 * Sends a plugin's request as a connected account. Teme signs it, renews the
 * account's keys once when the service answers 401 (or the key has run out),
 * and marks the account as needing sign-in again when that doesn't help. The
 * plugin sees the answer, never a key.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\Input\RenewAccountTokensInput;
use App\Domain\Accounts\Operations\RenewAccountTokens;
use App\Domain\Site\SiteCopy;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Accounts\AccountRefused;
use Teme\Contracts\Accounts\OutboundAnswer;
use Teme\Contracts\Accounts\OutboundRequest;

final readonly class AccountSender
{
    /** A key this close to running out, in seconds, is renewed before it is used. */
    private const int RENEW_BEFORE = 30;

    public function __construct(private AccountProviders $providers, private AccountClient $client, private RenewAccountTokens $renew) {}

    /**
     * @param  string  $pluginCode  the plugin asking, which Teme records only as the reason for a renewal
     *
     * @throws AccountRefused when the account can't be used now
     */
    public function send(string $pluginCode, ConnectedAccount $account, OutboundRequest $request): OutboundAnswer
    {

        if (SiteCopy::holdsOutbound()) {
            throw new AccountRefused(__('This site is a copy, so it makes no outside calls.'));
        }
        $provider = $this->providers->find($account->provider) ?? throw new AccountRefused('That network isn’t available.');

        if ($account->expires_at !== null && $account->expires_at->subSeconds(self::RENEW_BEFORE)->isPast()) {
            $account = $this->renewed($pluginCode, $account, lasts: $account->expires_at->isFuture());
        }

        $answer = $this->client->send($provider, $account->server, (string) $account->token, $request);

        if ($answer->status === 401) {
            $account = $this->renewed($pluginCode, $account);
            $answer = $this->client->send($provider, $account->server, (string) $account->token, $request);

            if ($answer->status === 401) {
                $this->renew->execute(new RenewAccountTokensInput($account->id, $pluginCode, rejected: true, refusedAfterRenewal: true));

                throw new AccountRefused('The account needs its person to sign in again.');
            }
        }

        $this->touch($account);

        return $answer;
    }

    /**
     * The account with its keys renewed, or the refusal when it can't be. A
     * service that can't be reached says nothing of the account, which stays
     * connected (issue 1489): with a key that still lasts it is used as it
     * is, else the plugin tries again later.
     *
     * @throws AccountRefused
     */
    private function renewed(string $pluginCode, ConnectedAccount $account, bool $lasts = false): ConnectedAccount
    {
        $outcome = $this->renew->execute(new RenewAccountTokensInput($account->id, $pluginCode, rejected: true));

        if ($outcome === RenewAccountTokens::UNREACHABLE) {
            return $lasts ? $account : throw new AccountRefused('The network couldn’t renew the account’s key just now. Try again later.');
        }

        $fresh = ConnectedAccount::query()->find($account->id);

        if ($fresh === null || $fresh->state !== ConnectedAccount::CONNECTED) {
            throw new AccountRefused('The account needs its person to sign in again.');
        }

        return $fresh;
    }

    /**
     * Notes the use, at most once a minute; a record for people to read, never read to decide anything.
     */
    private function touch(ConnectedAccount $account): void
    {
        $now = Date::now();

        DB::table('connected_accounts')
            ->where('id', $account->id)
            ->where(fn ($query) => $query->whereNull('last_used_at')->orWhere('last_used_at', '<=', $now->subMinute()))
            ->update(['last_used_at' => $now]);
    }
}
