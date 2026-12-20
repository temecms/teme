<?php

/**
 * Renews one account's keys before they expire (the operator's hourly run),
 * or after a service refused the current key (a plugin's request answered
 * 401). When the service refuses the renewal, or the account has no way to
 * renew, it is marked as needing its person to sign in again and plugins that
 * use the provider are told after the commit. The service is asked in
 * prepare(), outside the transaction.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations;

use App\Domain\Accounts\AccountApps;
use App\Domain\Accounts\AccountClient;
use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\AccountRefusedByService;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\Input\RenewAccountTokensInput;
use App\Domain\Site\SiteCopy;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Accounts\AccountReconnectNeeded;
use Teme\Contracts\Operations\OperationInput;

final class RenewAccountTokens extends BaseOperation
{
    /** Nothing needed doing, or someone else already did it. */
    public const string SKIPPED = 'skipped';

    /** New keys were kept. */
    public const string RENEWED = 'renewed';

    /** The account now needs its person to sign in again. */
    public const string RECONNECT = 'reconnect';

    /** The service didn't answer; the next run tries again. */
    public const string UNREACHABLE = 'unreachable';

    public function __construct(private readonly AccountProviders $providers, private readonly AccountClient $client, private readonly AccountApps $apps) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var RenewAccountTokensInput $input */
        // The operator's schedule, or the door of a plugin whose request the service has just refused.
        if (($input->pluginCode === null && Operator::isPresent()) || ($input->pluginCode !== null && $input->rejected)) {
            return;
        }

        throw new AuthorizationException('Only the operator’s schedule, or a refused request, renews an account’s keys.');
    }

    protected function prepare(OperationInput $input): OperationInput
    {
        /** @var RenewAccountTokensInput $input */
        $account = ConnectedAccount::query()->find($input->accountId);

        // A copy never renews: many services hand out a new renewal key each time, which would sign the real site out (issue 1224).
        if ($account === null || $account->state !== ConnectedAccount::CONNECTED || SiteCopy::holdsOutbound()) {
            return $input->withAnswer(self::SKIPPED, null, null);
        }

        $provider = $this->providers->find($account->provider);
        $app = $provider === null ? null : $this->apps->find($provider, $account->server);
        $seen = self::fingerprint($account);
        $canRenew = $provider !== null && $provider->refresh && $account->refresh_token !== null && $app !== null;

        if ($input->refusedAfterRenewal) {
            return $input->withAnswer(self::RECONNECT, $seen, null);
        }

        if (! $canRenew) {
            // No way to renew: only a refused key says the person must sign in again.
            return $input->withAnswer($input->rejected ? self::RECONNECT : self::SKIPPED, $seen, null);
        }

        try {
            $renewed = $this->client->renew($provider, $account->server, $account->refresh_token, $app);
        } catch (AccountRefusedByService $refusal) {
            return $input->withAnswer($refusal->final ? self::RECONNECT : self::UNREACHABLE, $seen, null);
        }

        return $input->withAnswer(self::RENEWED, $seen, $renewed);
    }

    protected function validate(OperationInput $input): void
    {
        // The account is found under its lock, in perform().
    }

    /**
     * @return string RENEWED, RECONNECT, UNREACHABLE or SKIPPED
     */
    protected function perform(OperationInput $input): string
    {
        /** @var RenewAccountTokensInput $input */
        if ($input->outcome === null || $input->outcome === self::SKIPPED || $input->outcome === self::UNREACHABLE) {
            return $input->outcome ?? self::SKIPPED;
        }

        $account = ConnectedAccount::query()->lockForUpdate()->find($input->accountId);

        // Changed since the service was asked: another request renewed it, or a person signed in again.
        if ($account === null || $account->state !== ConnectedAccount::CONNECTED || self::fingerprint($account) !== $input->keyAtStart) {
            return self::SKIPPED;
        }

        if ($input->outcome === self::RENEWED && $input->renewed !== null) {
            $account->forceFill([
                'token' => $input->renewed->token,
                'refresh_token' => $input->renewed->refreshToken,
                'expires_at' => $input->renewed->expiresAt,
            ])->save();

            return self::RENEWED;
        }

        $account->forceFill(['state' => ConnectedAccount::RECONNECT])->save();

        $provider = $account->provider;
        $id = $account->id;
        $this->notifyAfterCommit(AccountReconnectNeeded::class, fn (): AccountReconnectNeeded => new AccountReconnectNeeded($provider, $id));

        return self::RECONNECT;
    }

    /**
     * Stands for the keys held, so a change between asking and writing is seen.
     */
    private static function fingerprint(ConnectedAccount $account): string
    {
        return hash('sha256', ($account->token ?? '').'|'.($account->refresh_token ?? ''));
    }
}
