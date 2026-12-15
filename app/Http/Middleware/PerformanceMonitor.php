<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/*
 * Configurable per-request performance monitoring (config/performance.php).
 * When disabled (default) it returns immediately and adds no listeners.
 * Logs only metadata: method, route, status, timings, query counts, memory, sizes.
 */
class PerformanceMonitor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('performance.enabled')) {
            return $next($request);
        }

        $start = hrtime(true);
        $requestId = $this->requestId($request);
        $slowQueryMs = (float) config('performance.slow_query_ms', 300);
        $channel = config('performance.log_channel', 'performance');

        Log::shareContext(['request_id' => $requestId]);

        $queryCount = 0;
        $queryMs = 0.0;

        DB::listen(function (QueryExecuted $query) use (&$queryCount, &$queryMs, $slowQueryMs, $channel, $requestId) {
            $queryCount++;
            $queryMs += $query->time;

            if ($query->time >= $slowQueryMs) {
                /* SQL text only (placeholders), never the bound values */
                Log::channel($channel)->warning('slow_query', [
                    'request_id' => $requestId,
                    'ms' => round($query->time, 2),
                    'sql' => Str::limit($query->sql, 2000),
                    'connection' => $query->connectionName,
                ]);
            }
        });

        $response = $next($request);

        $totalMs = (hrtime(true) - $start) / 1e6;
        $route = $request->route();
        $content = $response->getContent();
        $size = $content === false ? null : strlen($content);

        $metrics = [
            'request_id' => $requestId,
            'method' => $request->getMethod(),
            'route' => $route?->uri() ?? $request->path(),
            'status' => $response->getStatusCode(),
            'ms' => round($totalMs, 2),
            'db_ms' => round($queryMs, 2),
            'queries' => $queryCount,
            'memory_peak_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
            'response_bytes' => $size,
            'user_id' => $request->user()?->getAuthIdentifier(),
        ];

        $isSlow = $totalMs >= (float) config('performance.slow_request_ms', 1000);
        $tooManyQueries = $queryCount > (int) config('performance.max_queries', 50);

        if ($isSlow || $tooManyQueries || $response->getStatusCode() >= 500) {
            Log::channel($channel)->warning($isSlow ? 'slow_request' : ($tooManyQueries ? 'high_query_count' : 'server_error'), $metrics);
        } elseif (config('performance.log_all')) {
            Log::channel($channel)->info('request', $metrics);
        }

        if (config('performance.expose_headers')) {
            $response->headers->set('X-Request-Id', $requestId);
            $response->headers->set('Server-Timing', sprintf(
                'app;dur=%.1f, db;dur=%.1f, queries;desc="%d"',
                $totalMs,
                $queryMs,
                $queryCount
            ));
        }

        return $response;
    }

    /* reuse a well-formed incoming correlation id, otherwise generate one */
    private function requestId(Request $request): string
    {
        $incoming = (string) $request->headers->get('X-Request-Id', '');

        return preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming) ? $incoming : (string) Str::uuid();
    }
}
