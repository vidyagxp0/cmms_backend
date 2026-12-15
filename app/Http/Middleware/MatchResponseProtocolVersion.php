<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Responses created before routing never pass through Response::prepare(), so
 * they keep Symfony's default protocol version, HTTP/1.0. The main case is the
 * CORS preflight (OPTIONS) answered by Laravel's HandleCors middleware: under
 * Apache mod_php it went out as "HTTP/1.0 204" with "Connection: close", so
 * every preflight opened and tore down its own TCP (and TLS) connection.
 *
 * This only aligns the status-line version with the request's (as prepare()
 * does for routed responses). Status, headers and body are unchanged.
 */
class MatchResponseProtocolVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getProtocolVersion() === '1.0' && $request->server('SERVER_PROTOCOL') !== 'HTTP/1.0') {
            $response->setProtocolVersion('1.1');
        }

        return $response;
    }
}
