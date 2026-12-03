<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Gatekeeper;

use Teme\Contracts\Routes\PublicCookie;
use Teme\Contracts\Routes\PublicRequest;
use Teme\Contracts\Routes\PublicResponse;
use Teme\Contracts\Routes\PublicRoute;

/**
 * Sets its own cookie, another plugin's, an allowed header and one that isn't.
 */
final class SetCookies implements PublicRoute
{
    public function handle(PublicRequest $request): PublicResponse
    {
        return (new PublicResponse(200, 'text/plain; charset=UTF-8', 'cookies', [
            'Retry-After' => '30',
            'Set-Cookie' => 'sneaky=1',
            'X-Frame-Options' => 'ALLOWALL',
        ]))
            ->withCookie(new PublicCookie('gatekeeper_seen', 'yes', 600))
            ->withCookie(new PublicCookie('inbound_seen', 'yes', 600))
            ->withCookie(new PublicCookie('teme_pass_gatekeeper', 'forged', 600));
    }
}
