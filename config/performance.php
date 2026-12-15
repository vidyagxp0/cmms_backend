<?php

/*
 * Lightweight API performance monitoring (see app/Http/Middleware/PerformanceMonitor.php).
 * Everything is OFF by default so production behaviour/overhead is unchanged until enabled.
 * Never logs request/response payloads, SQL bindings, tokens or passwords.
 */
return [

    /* master switch: request timing, query counting, slow request / slow query logging */
    'enabled' => (bool) env('PERF_MONITORING', false),

    /* log a request whose total backend time exceeds this many milliseconds */
    'slow_request_ms' => (int) env('PERF_SLOW_REQUEST_MS', 1000),

    /* log an individual SQL statement (without bindings) slower than this many milliseconds */
    'slow_query_ms' => (int) env('PERF_SLOW_QUERY_MS', 300),

    /* log a request that runs more than this many SQL statements (N+1 detector) */
    'max_queries' => (int) env('PERF_MAX_QUERIES', 50),

    /* log every request (not only slow ones) - useful while profiling locally */
    'log_all' => (bool) env('PERF_LOG_ALL', false),

    /* expose X-Request-Id and Server-Timing (app;dur, db;dur, queries) response headers */
    'expose_headers' => (bool) env('PERF_EXPOSE_HEADERS', false),

    /* log channel the measurements are written to (configured in config/logging.php) */
    'log_channel' => env('PERF_LOG_CHANNEL', 'performance'),
];
