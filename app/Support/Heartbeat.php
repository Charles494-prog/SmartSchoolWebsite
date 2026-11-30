<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/** Last-seen timestamps for the scheduler and the queue worker, read by /health. */
class Heartbeat
{
    public static function scheduler(): void
    {
        Cache::forever('heartbeat:scheduler', now()->timestamp);
        dispatch(fn () => Cache::forever('heartbeat:queue', now()->timestamp));
    }

    /** Seconds since the last beat, or null if never seen. */
    public static function age(string $which): ?int
    {
        $t = Cache::get('heartbeat:'.$which);

        return $t ? max(0, now()->timestamp - (int) $t) : null;
    }
}
