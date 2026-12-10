<?php

/**
 * Keeps the site's own app for one provider: its client id, and its secret
 * encrypted and never shown again. Asks for the password in place, as a key
 * that signs in as the site does. A plugin never receives either.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations;

use App\Domain\Accounts\AccountAccess;
use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\Models\AccountAppKey;
use App\Domain\Accounts\Operations\Input\SaveAccountAppKeysInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\Operations\RequiresElevation;

final class SaveAccountAppKeys extends BaseOperation implements RequiresElevation
{
    /** The longest client id or secret, in characters. */
    public const int MOST = 500;

    public function __construct(private readonly AccountProviders $providers) {}

    public function requiresElevation(OperationInput $input): bool
    {
        return true;
    }

    protected function authorize(OperationInput $input): void
    {
        AccountAccess::require($input->actorId());
    }

    protected function validate(OperationInput $input): void
    {
        /** @var SaveAccountAppKeysInput $input */
        $problems = [];

        $provider = $this->providers->find($input->provider);

        if ($provider === null) {
            $problems['provider'] = __('Teme doesn’t know that network.');
        } elseif ($provider->registersItself()) {
            $problems['provider'] = __('Teme registers its own app on each :provider server, so there are no keys to keep.', ['provider' => $provider->name]);
        }

        $id = trim($input->clientId);

        if ($id === '' || mb_strlen($id) > self::MOST || preg_match('/[\r\n]/', $id) === 1) {
            $problems['client_id'] = __('The app’s client id is 1 to 500 characters on one line.');
        }

        if ($input->clientSecret !== null && (mb_strlen($input->clientSecret) > self::MOST || preg_match('/[\r\n]/', $input->clientSecret) === 1)) {
            $problems['client_secret'] = __('The app’s secret is at most 500 characters on one line.');
        }

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    protected function perform(OperationInput $input): AccountAppKey
    {
        /** @var SaveAccountAppKeysInput $input */
        $keys = AccountAppKey::query()->lockForUpdate()->find($input->provider) ?? new AccountAppKey(['provider' => $input->provider, 'client_secret' => '']);

        $keys->client_id = trim($input->clientId);

        if ($input->clientSecret !== null) {
            $keys->client_secret = trim($input->clientSecret);
        }

        $keys->changed_by = $input->actorId === null ? null : (int) $input->actorId;
        $keys->save();

        return $keys;
    }
}
