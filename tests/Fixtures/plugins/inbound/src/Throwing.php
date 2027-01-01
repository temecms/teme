<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Inbound;

use RuntimeException;
use Teme\Contracts\Routes\PublicRequest;
use Teme\Contracts\Routes\PublicResponse;
use Teme\Contracts\Routes\PublicRoute;

/**
 * Throws so the dispatcher can show a contained 500, or, when a test binds
 * `inbound.zero`, answers a status no server can send.
 */
final class Throwing implements PublicRoute
{
    public function handle(PublicRequest $request): PublicResponse
    {
        if (app()->bound('inbound.zero')) {
            return new PublicResponse(0, 'text/plain; charset=UTF-8', '');
        }

        throw new RuntimeException('inbound fixture blew up');
    }
}
