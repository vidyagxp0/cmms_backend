<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every response produced by Laravel in this application is dynamic and most
 * are authenticated (records, workflow stages, audit trails, e-signatures,
 * reports, attachments). None of them may be reused by a browser, proxy or
 * CDN after the data changes or a new release is deployed.
 *
 * Registered as global middleware (bootstrap/app.php), so it also covers
 * error responses: 401/403/404/405/419/422/429/5xx rendered by the exception
 * handler pass back through it.
 *
 * A response that explicitly opts into caching (`public`, a positive
 * `max-age` or `s-maxage`) is left untouched, so a future endpoint that is
 * meant to be cacheable is not silently overridden. No current endpoint does.
 *
 * Also stamps `X-App-Release` with the deployed backend release
 * (config('app.release'), written by deploy/deploy.sh). The deploy health
 * check uses it to prove that the PHP runtime serving HTTP traffic (not just
 * the CLI) is running the new code and configuration.
 */
class PreventStaleResponses
{
    public const CACHE_CONTROL = 'no-store, no-cache, must-revalidate, private, max-age=0';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->explicitlyCacheable($response)) {
            $response->headers->set('Cache-Control', self::CACHE_CONTROL);
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        $release = config('app.release');
        if (is_string($release) && $release !== '') {
            $response->headers->set('X-App-Release', $release);
        }

        return $response;
    }

    private function explicitlyCacheable(Response $response): bool
    {
        $headers = $response->headers;

        return $headers->hasCacheControlDirective('public')
            || (int) $headers->getCacheControlDirective('max-age') > 0
            || (int) $headers->getCacheControlDirective('s-maxage') > 0;
    }
}
