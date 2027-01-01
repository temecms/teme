<?php

/**
 * The page an app sends its person to when it connects (issue 1880): what may
 * it do here? Passport checks the app's request and gives its code; what the
 * person ticked is AllowApp's to keep, before any code is given. The page
 * after it sends the browser back to the app, and is there for when it can't.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Mcp;

use App\Domain\ManageApi\Apps\AppAccess;
use App\Domain\ManageApi\Apps\ConnectedApps;
use App\Domain\ManageApi\ManageApiAccess;
use App\Domain\ManageApi\ManageApiSettings;
use App\Domain\ManageApi\Operations\AllowApp;
use App\Domain\ManageApi\Operations\Input\AllowAppInput;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Passport\Bridge\Client as AskedFor;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\User as Person;
use Laravel\Passport\Client;
use Laravel\Passport\Contracts\AuthorizationViewResponse;
use Laravel\Passport\Exceptions\OAuthServerException;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use Symfony\Component\HttpFoundation\Response;

final class AppPermissionController extends Controller
{
    /** The session's name for the app whose page is open: its ID, its name and the address that opened the page. */
    private const string APP = 'teme.app_asking';

    /** The session's name for the answer just given, for the page after it. */
    private const string ANSWER = 'teme.app_answered';

    public function show(Request $request): Response
    {
        $why = match (true) {
            ! ManageApiSettings::on() => 'off',
            $request->user()?->can(ManageApiAccess::ABILITY) !== true => 'not-yours',
            default => null,
        };

        if ($why !== null) {
            return self::page($request, ['state' => $why]);
        }

        try {
            /** @var Response|AuthorizationViewResponse $answer */
            $answer = app()->call([app(AuthorizationController::class), 'authorize']);
        } catch (OAuthServerException $refusal) {
            $answer = $refusal->getResponse();

            // One the app is told of itself goes back to it; for the rest there is no address to trust.
            if (! $answer->isRedirection()) {
                return self::page($request, ['state' => 'unknown']);
            }
        }

        // Signing in leads here from the admin's own script, which can't follow the browser to another site.
        return $answer instanceof Response ? Inertia::location((string) $answer->headers->get('Location')) : $answer->toResponse($request);
    }

    /**
     * What the page shows of the app that asks; Passport calls it once the request is a good one.
     *
     * @param  array{client: Client, authToken: string}  $asked
     */
    public static function ask(array $asked, ConnectedApps $apps, Request $request): Response
    {
        $app = $asked['client'];
        $connection = $apps->connection((string) $app->id, (string) $request->user()?->getAuthIdentifier());
        $request->session()->put(self::APP, ['id' => (string) $app->id, 'name' => ConnectedApps::nameOf($app), 'address' => $request->fullUrl()]);

        return self::page($request, [
            'state' => 'ask',
            'app' => ConnectedApps::nameOf($app),
            'person' => (string) $request->user()?->name,
            'goesTo' => self::goesTo($request),
            'token' => $asked['authToken'],
            'groups' => AppAccess::groups(),
            'sets' => AppAccess::sets(),
            // The third set, unless the app is connected already.
            'may' => $connection === null ? AppAccess::sets()[2]['may'] : AppAccess::ticksOf($connection->abilities),
        ]);
    }

    public function allow(Request $request, AllowApp $allow): RedirectResponse
    {
        $app = $this->stillAsking($request);
        $abilities = AppAccess::abilitiesOf((array) $request->input('may', []));
        // First what it may do, then its code: an app never holds one without the other.
        $allow->execute(new AllowAppInput($app['id'], $abilities, (string) $request->user()?->getAuthIdentifier()));

        return $this->answered($request, $app, fn (): Response => app()->call([app(ApproveAuthorizationController::class), 'approve']), AppAccess::inWords($abilities));
    }

    public function refuse(Request $request): RedirectResponse
    {
        return $this->answered($request, $this->stillAsking($request), fn (): Response => app()->call([app(DenyAuthorizationController::class), 'deny']));
    }

    /**
     * A no from the sign-in page, before anyone has signed in.
     */
    public function decline(Request $request): RedirectResponse
    {
        $app = AskingApp::waiting($request);

        if ($app === null) {
            return to_route('login');
        }

        $request->session()->forget('url.intended');

        return self::done($request, $app->name, $app->address, $app->refusal());
    }

    /**
     * After an answer: the browser goes back to the app by itself, once. What
     * is left is for an app on this device, which leaves the page open, and
     * for a browser that couldn't.
     */
    public function answer(Request $request): Response
    {
        $answer = $request->session()->get(self::ANSWER);

        if (! is_array($answer)) {
            return to_route('dashboard');
        }

        $request->session()->put(self::ANSWER, [...$answer, 'go' => false]);

        return Inertia::render('auth/app-answered', $answer)->toResponse($request);
    }

    /**
     * The app the page asks about, while it is the one this person was last
     * shown: not an older page, nor another site's form.
     *
     * @return array{id: string, name: string, address: string}
     */
    private function stillAsking(Request $request): array
    {
        abort_unless(ManageApiSettings::on(), 404);
        $token = $request->session()->get('authToken');
        $app = $request->session()->get(self::APP);

        if (! is_string($token) || ! is_array($app) || ! hash_equals($token, (string) $request->input('auth_token'))) {
            throw ValidationException::withMessages(['app' => __('This page is out of date. Go back to the app and connect again.')]);
        }

        /** @var array{id: string, name: string, address: string} $app */
        return $app;
    }

    /**
     * @param  array{id: string, name: string, address: string}  $app
     * @param  Closure(): Response  $answer  Passport's, which names the app's address
     * @param  string|null  $may  what it may do now, in a sentence; null when it was refused
     */
    private function answered(Request $request, array $app, Closure $answer, ?string $may = null): RedirectResponse
    {
        try {
            $response = $answer();
        } catch (OAuthServerException $refusal) {
            $response = $refusal->getResponse();
        }

        $request->session()->forget(self::APP);

        return self::done($request, $app['name'], $app['address'], (string) $response->headers->get('Location'), $may);
    }

    private static function done(Request $request, string $app, string $address, string $back, ?string $may = null): RedirectResponse
    {
        $request->session()->put(self::ANSWER, ['app' => $app, 'may' => $may, 'back' => $back, 'again' => $address, 'go' => true]);

        return to_route('apps.answer');
    }

    /** The site the browser goes to next, or null for an app on the person's own device. */
    private static function goesTo(Request $request): ?string
    {
        $asked = unserialize((string) $request->session()->get('authRequest'), ['allowed_classes' => [AuthorizationRequest::class, AskedFor::class, Scope::class, Person::class]]);
        $address = $asked instanceof AuthorizationRequest ? ($asked->getRedirectUri() ?? '') : '';
        $host = strtolower((string) parse_url($address, PHP_URL_HOST));

        return str_starts_with(strtolower($address), 'https://') && $host !== '' ? $host : null;
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private static function page(Request $request, array $props): Response
    {
        return Inertia::render('auth/allow-app', $props)->toResponse($request);
    }
}
