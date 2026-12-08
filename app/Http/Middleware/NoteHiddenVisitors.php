<?php

/**
 * Right after the proxies are trusted, notes a request whose forwarded
 * address was ignored because its proxy isn't trusted (issue 994).
 *
 * @package Teme
 * @since   next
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
     * The global middleware with this note taken right after TrustProxies.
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

        array_splice($global, $proxies + 1, 0, [self::class]);

        return $global;
    }
}
