<?php

/**
 * Refuses a request the security plugins' rules refuse, right after the
 * proxies are trusted and before CORS, the 304 check and the page cache, so
 * a stored page is refused too (issue 357). No plugin code runs and no query
 * is made; the refusal, and what a watch-only rule set only watched, is
 * logged after the answer is sent.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Security\Gates\GateRefusal;
use App\Domain\Security\Gates\GateRefusals;
use App\Domain\Security\Gates\RequestGate;
use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

final readonly class GateRequests
{
    public function __construct(private RequestGate $gate) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $refusal = $this->gate->refusal($request);

        if ($refusal === null) {
            return $next($request);
        }

        $request->attributes->set(self::class, $refusal);

        return $refusal->response();
    }

    /**
     * The global middleware with this gate right after TrustProxies; throws
     * when there is no TrustProxies, rather than gating before the
     * visitor's address is known.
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
            throw new LogicException('The request gate follows TrustProxies, which the global middleware lacks.');
        }

        array_splice($global, $proxies + 1, 0, [self::class]);

        return $global;
    }

    /**
     * Logs the refusal once the answer is sent.
     */
    public function terminate(Request $request, Response $response): void
    {
        $refusal = $request->attributes->get(self::class);

        if ($refusal instanceof GateRefusal) {
            app(GateRefusals::class)->record($refusal, (string) $request->ip());
        }

        foreach ((array) $request->attributes->get(RequestGate::WATCHED, []) as $watched) {
            if ($watched instanceof GateRefusal) {
                app(GateRefusals::class)->watch($watched, (string) $request->ip());
            }
        }
    }
}
