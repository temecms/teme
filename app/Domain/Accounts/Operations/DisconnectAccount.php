<?php

/**
 * Disconnects an account straight away: its keys are deleted, so no plugin
 * can use it again, and it stays in the list marked revoked so a person can
 * see what was connected and connect it again. Plugins that use the provider
 * are told after the commit.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations;

use App\Domain\Accounts\AccountAccess;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\Input\DisconnectAccountInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Accounts\AccountRemoved;
use Teme\Contracts\Operations\OperationInput;

final class DisconnectAccount extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        AccountAccess::require($input->actorId());
    }

    protected function validate(OperationInput $input): void
    {
        // The account is found under its lock, in perform().
    }

    /**
     * @return bool whether the account was working or waiting to sign in again until now
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var DisconnectAccountInput $input */
        $account = ConnectedAccount::query()->lockForUpdate()->find($input->accountId)
            ?? throw ValidationException::withMessages(['account' => __('This account no longer exists.')]);

        if ($account->state === ConnectedAccount::REVOKED) {
            return false;
        }

        $account->forceFill([
            'state' => ConnectedAccount::REVOKED,
            'token' => null,
            'refresh_token' => null,
            'expires_at' => null,
        ])->save();

        $provider = $account->provider;
        $id = $account->id;
        $this->notifyAfterCommit(AccountRemoved::class, fn (): AccountRemoved => new AccountRemoved($provider, $id));

        return true;
    }
}
