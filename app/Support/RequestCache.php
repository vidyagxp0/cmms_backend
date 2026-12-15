<?php

namespace App\Support;

/*
 * Request-scoped memoization.
 *
 * Registered as a *scoped* container binding, so it is discarded at the end of
 * every HTTP request and between queue jobs (Laravel flushes scoped instances),
 * which means values can never leak across users/requests or go stale in a
 * long-running worker. Use it only for lookups whose result cannot change
 * within the same request (e.g. id => name of a user/stage/process).
 */
class RequestCache
{
    private array $items = [];

    public static function remember(string $key, callable $resolver): mixed
    {
        $cache = app(self::class);

        if (!array_key_exists($key, $cache->items)) {
            $cache->items[$key] = $resolver();
        }

        return $cache->items[$key];
    }

    public static function forget(string $key): void
    {
        unset(app(self::class)->items[$key]);
    }
}
