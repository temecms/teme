<?php

/**
 * Settings › Connected accounts: shows the page, sends the person to the
 * service to sign in, receives them back, and disconnects. Each change is an
 * Operation's; this only turns a request into its input and its result into a
 * toast.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\Accounts\AccountAuthorizations;
use App\Domain\Accounts\Operations\ConnectAccount;
use App\Domain\Accounts\Operations\DisconnectAccount;
use App\Domain\Accounts\Operations\Input\ConnectAccountInput;
use App\Domain\Accounts\Operations\Input\DisconnectAccountInput;
use App\Domain\Accounts\Operations\Input\ReconnectAccountInput;
use App\Domain\Accounts\Operations\Input\SaveAccountAppKeysInput;
use App\Domain\Accounts\Operations\ReconnectAccount;
use App\Domain\Accounts\Operations\SaveAccountAppKeys;
use App\Domain\Accounts\Queries\ConnectedAccountsScreen;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

final class ConnectedAccountsController extends Controller
{
    public function show(ConnectedAccountsScreen $screen): Response
    {
        return Inertia::render('settings/connected-accounts', $screen->data());
    }

    /**
     * Sends the person to the service's sign-in page.
     */
    public function connect(Request $request, AccountAuthorizations $authorizations): BaseResponse
    {
        $request->validate(['provider' => ['required', 'string', 'max:32'], 'server' => ['nullable', 'string', 'max:253']]);

        $address = $authorizations->begin($request->session(), (string) $request->input('provider'), $request->input('server'), null, route('settings.accounts.callback'));

        return Inertia::location($address);
    }

    public function reconnect(Request $request, string $account, AccountAuthorizations $authorizations): BaseResponse
    {
        $row = $authorizations->accountToSignInAgain($account);

        $address = $authorizations->begin($request->session(), $row['provider'], $row['server'], $account, route('settings.accounts.callback'));

        return Inertia::location($address);
    }

    /**
     * Where the service sends the person back: connects or reconnects, or says
     * why nothing changed.
     */
    public function callback(Request $request, AccountAuthorizations $authorizations, ConnectAccount $connect, ReconnectAccount $reconnect): RedirectResponse
    {
        $pending = $authorizations->take($request->session());
        $actor = (string) $request->user()?->getAuthIdentifier();

        if ($request->query('error') !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Nothing was connected: the service wasn’t given permission.')]);

            return to_route('settings.accounts');
        }

        $code = $request->query('code');
        $state = $request->query('state');
        $code = is_string($code) ? $code : null;
        $state = is_string($state) ? $state : null;
        $redirectUri = route('settings.accounts.callback');

        try {
            $account = $pending !== null && $pending['reconnect'] !== null
                ? $reconnect->execute(new ReconnectAccountInput($code, $state, $pending, $redirectUri, $actor))
                : $connect->execute(new ConnectAccountInput($code, $state, $pending, $redirectUri, $actor));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('settings.accounts');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Connected as :handle', ['handle' => $account->handle])]);

        return to_route('settings.accounts');
    }

    public function destroy(Request $request, string $account, DisconnectAccount $disconnect): RedirectResponse
    {
        $disconnect->execute(new DisconnectAccountInput($account, (string) $request->user()?->getAuthIdentifier()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Disconnected. Plugins can’t use it any more.')]);

        return to_route('settings.accounts');
    }

    /**
     * Keeps the site's app keys for one provider. The secret is never sent
     * back and never flashed into the session.
     */
    public function keys(Request $request, string $provider, SaveAccountAppKeys $save): JsonResponse
    {
        $secret = $request->input('client_secret');
        $input = new SaveAccountAppKeysInput(
            provider: $provider,
            clientId: (string) $request->input('client_id', ''),
            clientSecret: is_string($secret) && $secret !== '' ? $secret : null,
            actorId: (string) $request->user()?->getAuthIdentifier(),
        );

        // A refused save flashes the request's input into the session, which is stored as written.
        $request->replace($request->except(['client_secret']));

        $save->execute($input);

        return response()->json(['saved' => true], 200, ['Cache-Control' => 'no-store']);
    }
}
