<?php

/**
 * Registers Teme's own app on a server the first time an account connects
 * there, and keeps the client id and the encrypted secret for every later
 * connect to the same server. The service is asked in prepare(), outside the
 * transaction. A server that already has the app is not asked again.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts\Operations;

use App\Domain\Accounts\AccountAccess;
use App\Domain\Accounts\AccountAuthorizations;
use App\Domain\Accounts\AccountClient;
use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\AccountRefusedByService;
use App\Domain\Accounts\Models\AccountAppRegistration;
use App\Domain\Accounts\Operations\Input\RegisterAccountAppInput;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class RegisterAccountApp extends BaseOperation
{
    public function __construct(private readonly AccountProviders $providers, private readonly AccountClient $client) {}

    protected function authorize(OperationInput $input): void
    {
        AccountAccess::require($input->actorId());
    }

    protected function prepare(OperationInput $input): OperationInput
    {
        /** @var RegisterAccountAppInput $input */
        $provider = $this->providers->find($input->provider);

        if ($provider === null || ! $provider->registersItself()) {
            throw ValidationException::withMessages(['provider' => __('Teme doesn’t register its app on that network.')]);
        }

        $server = $provider->serverField ? AccountAuthorizations::cleanServer($input->server) : '';

        if (AccountAppRegistration::query()->where('provider', $provider->key)->where('server', $server)->exists()) {
            return $input->withAnswer(true, null);
        }

        try {
            $made = $this->client->register($provider, $provider->serverField ? $server : null, $input->clientName, $input->redirectUri, $input->website);
        } catch (AccountRefusedByService $refusal) {
            throw ValidationException::withMessages(['provider' => $refusal->getMessage()]);
        }

        return $input->withAnswer(false, $made);
    }

    protected function validate(OperationInput $input): void
    {
        // The provider and the server were checked in prepare().
    }

    /**
     * @return bool whether the app was registered now; false when the server already had it
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var RegisterAccountAppInput $input */
        if ($input->made === null) {
            return false;
        }

        $provider = $this->providers->find($input->provider);
        $server = $provider !== null && $provider->serverField ? AccountAuthorizations::cleanServer($input->server) : '';

        // Two people connecting at once: the first registration stays, and the second app is left unused on the service.
        if (AccountAppRegistration::query()->where('provider', $input->provider)->where('server', $server)->lockForUpdate()->exists()) {
            return false;
        }

        AccountAppRegistration::query()->create([
            'provider' => $input->provider,
            'server' => $server,
            'client_id' => $input->made['client_id'],
            'client_secret' => $input->made['client_secret'],
            'registered_at' => Date::now(),
        ]);

        return true;
    }
}
