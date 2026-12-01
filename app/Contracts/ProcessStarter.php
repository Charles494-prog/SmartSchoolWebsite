<?php

namespace App\Contracts;

/** Starts long-running background programs (scheduler, queue worker, Reverb). Swapped for a fake in tests. */
interface ProcessStarter
{
    /**
     * Start `php artisan {args}` detached from this request. Returns the process ID, or null if it could not start.
     *
     * @param  list<string>  $args
     */
    public function startArtisan(array $args, string $logFile): ?int;

    public function isRunning(int $pid): bool;
}
