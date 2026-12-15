<?php

namespace App\Support;

use Dotenv\Repository\Adapter\AdapterInterface;
use PhpOption\None;
use PhpOption\Option;
use PhpOption\Some;

/**
 * Reads the real process environment (getenv) but never writes to it.
 *
 * Used instead of phpdotenv's PutenvAdapter on thread-safe PHP builds (see
 * bootstrap/app.php). On those builds putenv() is process-wide and is rolled
 * back at the end of each request, so concurrent requests loading .env race
 * and some requests boot without it. With this adapter:
 *  - .env values are written only to $_ENV / $_SERVER, which are per request;
 *  - variables set in the operating-system / service environment are still
 *    read and still take precedence over .env, exactly as before (nothing
 *    calls putenv any more, so getenv only ever returns real OS variables).
 */
final class ReadOnlyProcessEnvAdapter implements AdapterInterface
{
    private function __construct()
    {
        //
    }

    public static function create()
    {
        return \function_exists('getenv') ? Some::create(new self()) : None::create();
    }

    public static function make(): self
    {
        return new self();
    }

    public function read(string $name)
    {
        if (\strpos($name, "\0") !== false) {
            return None::create();
        }

        return Option::fromValue(\getenv($name), false)->filter(static fn ($value) => \is_string($value));
    }

    public function write(string $name, string $value)
    {
        return true;
    }

    public function delete(string $name)
    {
        return true;
    }
}
