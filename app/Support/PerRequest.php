<?php

namespace App\Support;

/**
 * Values computed once per HTTP request (or per console command), kept on the request itself so a new
 * request — including each request made inside a test — starts fresh. Use for small lookups that many
 * rows of one page need (grade scales, grade components); call forget() after writing what they read.
 */
class PerRequest
{
    public static function remember(string $key, callable $fn): mixed
    {
        $bag = request()->attributes;
        $key = 'per_request.'.$key;
        if (! $bag->has($key)) {
            $bag->set($key, $fn());
        }

        return $bag->get($key);
    }

    public static function forget(string ...$keys): void
    {
        foreach ($keys as $k) {
            request()->attributes->remove('per_request.'.$k);
        }
    }
}
