<?php

/**
 * Settings › Connected accounts: shows the page, sends the person to the
 * service to sign in, receives them back, and disconnects. Each change is an
 * Operation's; this only turns a request into its input and its result into a
 * toast.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Settings;

use App\Domain\Accounts\AccountAuthorizations;
use App\Domain\Accounts\AccountProviders;
use App\Domain\Accounts\Operations\ConnectAccount;
use App\Domain\Accounts\Operations\DisconnectAccount;
use App\Domain\Accounts\Operations\ForgetAccountApp;
use App\Domain\Accounts\Operations\Input\ConnectAccountInput;
use App\Domain\Accounts\Operations\Input\DisconnectAccountInput;
use App\Domain\Accounts\Operations\Input\ForgetAccountAppInput;
use App\Domain\Accounts\Operations\Input\ReconnectAccountInput;
use App\Domain\Accounts\Operations\Input\RegisterAccountAppInput;
use App\Domain\Accounts\Operations\Input\SaveAccountAppKeysInput;
use App\Domain\Accounts\Operations\ReconnectAccount;
use App\Domain\Accounts\Operations\RegisterAccountApp;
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
    public function connect(Request $request, AccountAuthorizations $authorizations, RegisterAccountApp $register): BaseResponse
    {
        $request->validate(['provider' => ['required', 'string', 'max:32'], 'server' => ['nullable', 'string', 'max:253']]);

        $provider = (string) $request->input('provider');
        $this->ensureApp($provider, $request->input('server'), $request, $register);

        $address = $authorizations->begin($request->session(), $provider, $request->input('server'), null, route('settings.accounts.callback'));

        return Inertia::location($address);
    }

    /**
     * Sends the person to the service to sign in again, or says why it can't:
     * a button has no field to show a refusal under (issue 1641).
     */
    public function reconnect(Request $request, string $account, AccountAuthorizations $authorizations, RegisterAccountApp $register): BaseResponse
    {
        try {
            $row = $authorizations->accountToSignInAgain($account);
            $this->ensureApp($row['provider'], $row['server'], $request, $register);

            $address = $authorizations->begin($request->session(), $row['provider'], $row['server'], $account, route('settings.accounts.callback'));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('settings.accounts');
        }

        return Inertia::location($address);
    }

    /**
     * Where the service sends the person back: connects or reconnects, or says
     * why nothing changed.
     */
    public function callback(Request $request, AccountAuthorizations $authorizations, ConnectAccount $connect, ReconnectAccount $reconnect, ForgetAccountApp $forget): RedirectResponse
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
            // The server didn't know Teme's app: forget it, so connecting again registers a new one.
            if (array_key_exists('app', $refused->errors()) && $pending !== null) {
                // A network people don't name a server of keeps its app under an empty one (issue 1584).
                $forget->execute(new ForgetAccountAppInput($pending['provider'], (string) $pending['server'], $actor, true));
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('settings.accounts');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Connected as :handle', ['handle' => $account->handle])]);

        return to_route('settings.accounts');
    }

    /**
     * Forgets the app Teme registered on one server, while no account uses it.
     */
    public function forget(Request $request, string $provider, string $server, ForgetAccountApp $forget): RedirectResponse
    {
        try {
            $forget->execute(new ForgetAccountAppInput($provider, strtolower($server), (string) $request->user()?->getAuthIdentifier()));
        } catch (ValidationException $refused) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($refused->errors())->flatten()->first()]);

            return to_route('settings.accounts');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Forgotten. Teme registers again the next time an account connects there.')]);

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

    /**
     * Where the service registers apps on request, makes sure Teme's app is
     * on the person's server before the person is sent to sign in.
     */
    private function ensureApp(string $provider, ?string $server, Request $request, RegisterAccountApp $register): void
    {
        $declared = app(AccountProviders::class)->find($provider);

        if ($declared === null || ! $declared->registersItself()) {
            return;
        }

        $register->execute(new RegisterAccountAppInput(
            provider: $provider,
            server: $server,
            clientName: (string) config('app.name', 'Teme'),
            redirectUri: route('settings.accounts.callback'),
            website: url('/'),
            actorId: (string) $request->user()?->getAuthIdentifier(),
        ));
    }
}
