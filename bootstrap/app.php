<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Support\Env;

/*
 * Thread-safe PHP (Windows Apache mod_php, threaded MPMs) runs many requests in
 * one process. putenv() is process-wide and is rolled back at the end of each
 * request, so concurrent requests loading .env race: one thread can see a
 * variable "already defined" by another thread, skip it, and then lose it when
 * that other request ends (boots as APP_ENV=production with an sqlite
 * connection, then fails with HTTP 500). Here .env values are written only to
 * $_ENV/$_SERVER, which are per request, while the process environment is
 * still read (OS/service variables keep overriding .env, as before) but never
 * written. Non-thread-safe builds (Linux PHP-FPM, CLI on Linux) are unaffected.
 */
if (PHP_ZTS) {
    Env::disablePutenv();
    Env::extend(fn () => \App\Support\ReadOnlyProcessEnvAdapter::make(), 'read-only-process-env');
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        /* no browser/proxy/CDN reuse of dynamic responses (incl. errors) + X-App-Release header */
        $middleware->prepend(\App\Http\Middleware\PreventStaleResponses::class);

        /* CORS preflights answered before routing keep HTTP/1.1 keep-alive (see class) */
        $middleware->prepend(\App\Http\Middleware\MatchResponseProtocolVersion::class);

        /* opt-in request timing / query metrics (config/performance.php), no-op when disabled */
        $middleware->prependToGroup('api', \App\Http\Middleware\PerformanceMonitor::class);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'users' => \App\Http\Middleware\UserAuthMiddleware::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
