<?php

/**
 * The page an app sends its person to when it connects (issue 1880): what may
 * it do here? Passport checks the app's request and gives its code; what the
 * person ticked is AllowApp's to keep, before any code is given.
 *
 * @package Teme
 * @since   next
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
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Passport\Bridge\Client as AskingApp;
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
    /** The session's name for the app whose page is open. */
    private const string APP = 'teme.app_asking';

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
            // One the app is told of itself goes back to it; for the rest there is no address to trust.
            return $refusal->getResponse()->isRedirection() ? $refusal->getResponse() : self::page($request, ['state' => 'unknown']);
        }

        return $answer instanceof Response ? $answer : $answer->toResponse($request);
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
        $request->session()->put(self::APP, (string) $app->id);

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

    public function allow(Request $request, AllowApp $allow): Response
    {
        $this->stillAsking($request);
        // First what it may do, then its code: an app never holds one without the other.
        $allow->execute(new AllowAppInput(
            (string) $request->session()->get(self::APP),
            AppAccess::abilitiesOf((array) $request->input('may', [])),
            (string) $request->user()?->getAuthIdentifier(),
        ));

        return $this->backToApp($request, fn (): Response => app()->call([app(ApproveAuthorizationController::class), 'approve']));
    }

    public function refuse(Request $request): Response
    {
        $this->stillAsking($request);

        return $this->backToApp($request, fn (): Response => app()->call([app(DenyAuthorizationController::class), 'deny']));
    }

    /**
     * The page is the one this person was last shown: not an older one, nor another site's form.
     */
    private function stillAsking(Request $request): void
    {
        abort_unless(ManageApiSettings::on(), 404);
        $token = $request->session()->get('authToken');

        if (! is_string($token) || ! hash_equals($token, (string) $request->input('auth_token'))) {
            throw ValidationException::withMessages(['app' => __('This page is out of date. Go back to the app and connect again.')]);
        }
    }

    /**
     * Sends the browser itself to the app's address: a form of the admin may only go to the admin.
     *
     * @param  Closure(): Response  $answer
     */
    private function backToApp(Request $request, Closure $answer): Response
    {
        try {
            $response = $answer();
        } catch (OAuthServerException $refusal) {
            $response = $refusal->getResponse();
        }

        $request->session()->forget(self::APP);

        return Inertia::location((string) $response->headers->get('Location', route('dashboard')));
    }

    /** The site the browser goes to next, or null for an app on the person's own device. */
    private static function goesTo(Request $request): ?string
    {
        $asked = unserialize((string) $request->session()->get('authRequest'), ['allowed_classes' => [AuthorizationRequest::class, AskingApp::class, Scope::class, Person::class]]);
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
