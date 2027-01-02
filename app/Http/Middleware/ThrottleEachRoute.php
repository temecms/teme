<?php

/**
 * Laravel's `throttle`, counted for each route by itself. With numbers, such
 * as `throttle:6,1`, Laravel counts a person's requests to every such route
 * together, so looking around a screen used up the few installs a minute
 * allows (issue 2120). Named limiters keep the key they give.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;

final class ThrottleEachRoute extends ThrottleRequests
{
    /**
     * Who asks, as Laravel has it, and which route they ask.
     *
     * @param  Request  $request
     */
    protected function resolveRequestSignature($request): string
    {
        $route = $request->route();
        $which = $route instanceof Route ? ($route->getName() ?? implode('|', $route->methods()).' '.$route->uri()) : '';

        return $which.':'.parent::resolveRequestSignature($request);
    }
}
