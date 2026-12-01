<?php

namespace App\Services;

use App\Contracts\ProcessStarter;
use App\Models\Setting;
use App\Support\Heartbeat;
use Illuminate\Support\Facades\Log;

/**
 * The background programs E-Skwela needs: the scheduler, the queue worker and (when chat uses it) Reverb.
 * Starts them detached, keeps a pid file in storage/app/pids, and never starts one twice.
 */
class BackgroundWorkers
{
    /** name => [artisan args, heartbeat key or null, max heartbeat age in seconds] */
    public const WORKERS = [
        'scheduler' => [['schedule:work'], 'scheduler', 180],
        'queue' => [['queue:work', '--sleep=3', '--tries=3'], 'queue', 600],
        'reverb' => [['reverb:start'], null, 0],
    ];

    public function __construct(private ProcessStarter $starter) {}

    /** Workers this school needs right now (Reverb only when chat is set to use it). @return list<string> */
    public static function needed(): array
    {
        $out = ['scheduler', 'queue'];
        if (Setting::get('chat.delivery') === 'reverb') {
            $out[] = 'reverb';
        }

        return $out;
    }

    /** $trustHeartbeat=false (start scripts) only trusts our own pid file, since a just-killed worker still has a fresh heartbeat. */
    public function isRunning(string $name, bool $trustHeartbeat = true): bool
    {
        [, $beat, $maxAge] = self::WORKERS[$name];
        if ($trustHeartbeat && $beat !== null) {
            $age = Heartbeat::age($beat);
            if ($age !== null && $age <= $maxAge) {
                return true;
            }
        }
        $pid = $this->pid($name);
        if ($pid !== null && $this->starter->isRunning($pid)) {
            return true;
        }

        // Reverb has no heartbeat: if something already answers on its port (started outside the app), it is running.
        return $name === 'reverb' && self::reverbAnswers();
    }

    public static function reverbAnswers(): bool
    {
        $host = (string) config('reverb.servers.reverb.host', '0.0.0.0');
        $host = in_array($host, ['0.0.0.0', '::', ''], true) ? '127.0.0.1' : $host;
        $sock = @fsockopen($host, (int) config('reverb.servers.reverb.port', 8080), $errno, $errstr, 0.5);
        if ($sock) {
            fclose($sock);

            return true;
        }

        return false;
    }

    /** @return 'started'|'running'|'failed' */
    public function start(string $name, bool $trustHeartbeat = true): string
    {
        abort_unless(isset(self::WORKERS[$name]), 404);
        if ($this->isRunning($name, $trustHeartbeat)) {
            return 'running';
        }
        @mkdir(dirname($this->pidFile($name)), 0775, true);
        $pid = $this->starter->startArtisan(self::WORKERS[$name][0], storage_path('logs/'.$name.'.log'));
        if (! $pid) {
            Log::error('worker.start_failed', ['worker' => $name]);

            return 'failed';
        }
        file_put_contents($this->pidFile($name), (string) $pid);
        Log::info('worker.started', ['worker' => $name, 'pid' => $pid]);

        return 'started';
    }

    public function pid(string $name): ?int
    {
        $f = $this->pidFile($name);
        $pid = is_file($f) ? (int) trim((string) file_get_contents($f)) : 0;

        return $pid > 0 ? $pid : null;
    }

    public function pidFile(string $name): string
    {
        return storage_path('app/pids/'.$name.'.pid');
    }
}
