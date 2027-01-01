<?php

/**
 * Signs in a call to the MCP server (issue 1880): with a token made in the
 * admin, or with the one an app was given when its person allowed it. Either
 * way the caller is kept on the request as the management API keeps it, and a
 * failure is answered and counted alike.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Mcp\Middleware;

use App\Domain\ManageApi\ApiKeys;
use App\Domain\ManageApi\Apps\ConnectedApps;
use App\Domain\ManageApi\ManageApiProblem;
use App\Http\Api\Manage\ManageRequest;
use App\Http\Api\Manage\Middleware\ThrottleManageAddress;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateApp
{
    public function __construct(private readonly ApiKeys $keys, private readonly ConnectedApps $apps) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $caller = match (true) {
            $token === '' => null,
            str_starts_with($token, ApiKeys::PREFIX) => $this->keys->signIn($token),
            default => $this->apps->signIn((new PsrHttpFactory)->createRequest($request)),
        };

        if ($caller === null) {
            // An app asks once without a token to learn where to sign in: no failure.
            if ($token !== '') {
                RateLimiter::hit(ThrottleManageAddress::key($request), 60);
            }

            throw ManageApiProblem::unauthorized();
        }

        $request->attributes->set(ManageRequest::CALLER, $caller);
        $request->setUserResolver(fn () => $caller->person());

        return $next($request);
    }
}
