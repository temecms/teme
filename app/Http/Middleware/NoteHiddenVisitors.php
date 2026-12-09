<?php

/**
 * Right after the proxies are trusted, notes a request whose forwarded
 * address was ignored because its proxy isn't trusted (issue 994).
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Deployment\Health\HiddenVisitorAddresses;
use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

final readonly class NoteHiddenVisitors
{
    public function __construct(private HiddenVisitorAddresses $hidden) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->hidden->note($request);

        return $next($request);
    }

    /**
     * The global middleware with this note taken after TrustProxies and the request gate.
     *
     * @param  list<class-string|string>  $global
     *
     * @return list<class-string|string>
     *
     * @throws LogicException
     */
    public static function placedIn(array $global): array
    {
        $proxies = array_search(TrustProxies::class, $global, true);

        if (! is_int($proxies)) {
            throw new LogicException('The hidden-address note follows TrustProxies, which the global middleware lacks.');
        }

        // After the request gate when it follows the proxies, which keeps its own place.
        $at = ($global[$proxies + 1] ?? null) === GateRequests::class ? $proxies + 2 : $proxies + 1;

        array_splice($global, $at, 0, [self::class]);

        return $global;
    }
}
