<?php

/**
 * The callback of connecting a new account: checks the state the session was
 * waiting for, trades the code for keys through the outbound checks before
 * the transaction opens, and keeps the account with its keys encrypted. An
 * account already connected under the same handle on the same server is
 * updated, never doubled.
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
use App\Domain\Accounts\Operations\Input\ConnectAccountInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class ConnectAccount extends BaseOperation
{
    public function __construct(private readonly AccountSignIn $signIn) {}

    protected function authorize(OperationInput $input): void
    {
        AccountAccess::require($input->actorId());
    }

    /**
     * The state and the proof are checked and the service is asked here,
     * outside the transaction: waiting on another service holds no lock.
     */
    protected function prepare(OperationInput $input): OperationInput
    {
        /** @var ConnectAccountInput $input */
        if ($input->pending !== null && $input->pending['reconnect'] !== null) {
            throw ValidationException::withMessages(['state' => __('That sign-in was for an account being connected again.')]);
        }

        return $input->withExchange($this->signIn->complete($input->pending, $input->state, $input->code, $input->redirectUri));
    }

    protected function validate(OperationInput $input): void
    {
        // The state, the code and the service's answer were checked in prepare().
    }

    protected function perform(OperationInput $input): ConnectedAccount
    {
        /** @var ConnectAccountInput $input */
        $exchange = $input->exchange ?? throw ValidationException::withMessages(['code' => __('Nothing was connected.')]);
        $pending = $input->pending ?? throw ValidationException::withMessages(['state' => __('Nothing was connected.')]);
        $handle = $exchange->handle !== '' ? $exchange->handle : 'account-'.Str::lower(Str::random(8));

        $account = ConnectedAccount::query()
            ->where('provider', $pending['provider'])
            ->whereRaw("coalesce(server, '') = ?", [(string) $pending['server']])
            ->where('handle', $handle)
            ->lockForUpdate()
            ->first() ?? new ConnectedAccount(['provider' => $pending['provider'], 'server' => $pending['server'], 'handle' => $handle]);

        $account->fill([
            'label' => $exchange->label !== '' ? $exchange->label : $handle,
            'token' => $exchange->token,
            'refresh_token' => $exchange->refreshToken,
            'expires_at' => $exchange->expiresAt,
            'state' => ConnectedAccount::CONNECTED,
            'connected_by' => $input->actorId === null ? null : (int) $input->actorId,
            'connected_at' => Date::now(),
        ])->save();

        return $account;
    }
}
