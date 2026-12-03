<?php

/**
 * Refuses a request the security plugins' rules refuse, right after the
 * proxies are trusted and before CORS, the 304 check and the page cache, so
 * a stored page is refused too (issue 357). No plugin code runs and no query
 * is made; the refusal is logged after the answer is sent.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Security\Gates\GateRefusal;
use App\Domain\Security\Gates\GateRefusals;
use App\Domain\Security\Gates\RequestGate;
use Closure;
use Illuminate\Http\Request;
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
     * Logs the refusal once the answer is sent.
     */
    public function terminate(Request $request, Response $response): void
    {
        $refusal = $request->attributes->get(self::class);

        if ($refusal instanceof GateRefusal) {
            app(GateRefusals::class)->record($refusal, (string) $request->ip());
        }
    }
}
