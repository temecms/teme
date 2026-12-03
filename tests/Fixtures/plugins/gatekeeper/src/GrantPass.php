<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Gatekeeper;

use Teme\Contracts\Routes\PublicRequest;
use Teme\Contracts\Routes\PublicResponse;
use Teme\Contracts\Routes\PublicRoute;

/**
 * Grants the visitor a pass for an hour.
 */
final class GrantPass implements PublicRoute
{
    public function handle(PublicRequest $request): PublicResponse
    {
        return (new PublicResponse(200, 'text/plain; charset=UTF-8', 'welcome'))->grantPass(3600);
    }
}
