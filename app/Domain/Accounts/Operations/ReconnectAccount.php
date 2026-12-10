<?php

/**
 * The callback of signing in again on an account that stopped working or was
 * disconnected: the same checks as connecting, and the person must sign in as
 * the same account, so a plugin's posts never move to another one.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations;

use App\Domain\Accounts\AccountAccess;
use App\Domain\Accounts\AccountSignIn;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\Input\ReconnectAccountInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class ReconnectAccount extends BaseOperation
{
    public function __construct(private readonly AccountSignIn $signIn) {}

    protected function authorize(OperationInput $input): void
    {
        AccountAccess::require($input->actorId());
    }

    protected function prepare(OperationInput $input): OperationInput
    {
        /** @var ReconnectAccountInput $input */
        if ($input->pending === null || $input->pending['reconnect'] === null) {
            throw ValidationException::withMessages(['state' => __('That sign-in didn’t start here, or took too long. Start again.')]);
        }

        return $input->withExchange($this->signIn->complete($input->pending, $input->state, $input->code, $input->redirectUri));
    }

    protected function validate(OperationInput $input): void
    {
        // Checked in prepare(); the account is found under its lock in perform().
    }

    protected function perform(OperationInput $input): ConnectedAccount
    {
        /** @var ReconnectAccountInput $input */
        $exchange = $input->exchange ?? throw ValidationException::withMessages(['code' => __('Nothing was connected.')]);
        $id = $input->pending['reconnect'] ?? throw ValidationException::withMessages(['state' => __('Nothing was connected.')]);

        $account = ConnectedAccount::query()->lockForUpdate()->find($id)
            ?? throw ValidationException::withMessages(['account' => __('This account no longer exists.')]);

        if ($exchange->handle !== '' && strcasecmp($exchange->handle, $account->handle) !== 0) {
            throw ValidationException::withMessages(['account' => __('That is a different account (:handle). Sign in as :expected, or connect it as a new account.', ['handle' => $exchange->handle, 'expected' => $account->handle])]);
        }

        $account->fill([
            'token' => $exchange->token,
            'refresh_token' => $exchange->refreshToken,
            'expires_at' => $exchange->expiresAt,
            'state' => ConnectedAccount::CONNECTED,
            'connected_by' => $input->actorId === null ? $account->connected_by : (int) $input->actorId,
            'connected_at' => Date::now(),
        ])->save();

        return $account;
    }
}
