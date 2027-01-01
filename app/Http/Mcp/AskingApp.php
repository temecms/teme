<?php

/**
 * The app that sent a person to the site before they had signed in (issue
 * 1880): the sign-in page says who asks, and lets them say no without signing
 * in. Read from the address they were going to, and only while it is a
 * request Passport would take.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Mcp;

use App\Domain\ManageApi\Apps\ConnectedApps;
use App\Domain\ManageApi\ManageApiSettings;
use Illuminate\Http\Request;
use Laravel\Passport\Bridge\User as Person;
use Laravel\Passport\Client;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;

final readonly class AskingApp
{
    /** Where an app sends its person. */
    private const string PATH = '/mcp/oauth/authorize';

    /**
     * @param  string  $address  the address it sent its person to, to ask again
     */
    private function __construct(public string $name, public string $address, private AuthorizationRequestInterface $asked) {}

    /**
     * The app whose request waits for this person to sign in, or null when none does.
     */
    public static function waiting(Request $request): ?self
    {
        $address = $request->session()->get('url.intended');

        if (! is_string($address) || parse_url($address, PHP_URL_PATH) !== self::PATH || ! ManageApiSettings::on()) {
            return null;
        }

        try {
            $asked = app(AuthorizationServer::class)->validateAuthorizationRequest((new PsrHttpFactory)->createRequest(Request::create($address)));
        } catch (OAuthServerException) {
            return null;
        }

        $app = Client::query()->find($asked->getClient()->getIdentifier());

        return $app === null ? null : new self(ConnectedApps::nameOf($app), $address, $asked);
    }

    /**
     * The app's own address with the answer no, as the standard says it.
     */
    public function refusal(): string
    {
        // Nobody has signed in, but the server wants someone to have said it.
        $this->asked->setUser(new Person('0'));
        $this->asked->setAuthorizationApproved(false);
        $answer = app(ResponseInterface::class);

        try {
            $answer = app(AuthorizationServer::class)->completeAuthorizationRequest($this->asked, $answer);
        } catch (OAuthServerException $no) {
            $answer = $no->generateHttpResponse($answer);
        }

        return $answer->getHeaderLine('Location');
    }
}
