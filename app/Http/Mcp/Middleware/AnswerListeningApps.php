<?php

/**
 * A GET to the MCP server's address (issue 1880). While the server is on, an
 * app asking for a stream is answered 405, as the protocol says for a server
 * that has none. Anyone else, and everyone while it is off, gets whatever the
 * site has at that address, as at any other.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Mcp\Middleware;

use App\Domain\ManageApi\ManageApiSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AnswerListeningApps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ManageApiSettings::on()) {
            return $next($request);
        }

        $answer = str_contains((string) $request->headers->get('Accept'), 'text/html')
            ? $next($request)
            : new Response('', 405, ['Allow' => 'POST']);
        // Never stored: the page cache would give an app a reader's page.
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }
}
