<?php

/**
 * Forgets Teme's app registration on one server, so the next connect there
 * registers afresh. A person may forget it only while no account on that
 * server uses it; Teme itself forgets it when the server says it doesn't
 * know the app.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations;

use App\Domain\Accounts\AccountAccess;
use App\Domain\Accounts\Models\AccountAppRegistration;
use App\Domain\Accounts\Models\ConnectedAccount;
use App\Domain\Accounts\Operations\Input\ForgetAccountAppInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class ForgetAccountApp extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        AccountAccess::require($input->actorId());
    }

    protected function validate(OperationInput $input): void
    {
        /** @var ForgetAccountAppInput $input */
        $used = ConnectedAccount::query()
            ->where('provider', $input->provider)
            ->whereRaw("coalesce(server, '') = ?", [$input->server])
            ->where('state', '!=', ConnectedAccount::REVOKED)
            ->exists();

        if ($used && ! $input->unknown) {
            throw ValidationException::withMessages(['server' => __('An account on :server still uses it. Disconnect that account first.', ['server' => $input->server])]);
        }
    }

    /**
     * @return bool whether a registration was forgotten
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var ForgetAccountAppInput $input */
        return AccountAppRegistration::query()
            ->where('provider', $input->provider)
            ->whereRaw("coalesce(server, '') = ?", [$input->server])
            ->delete() > 0;
    }
}
