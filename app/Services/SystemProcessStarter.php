<?php

namespace App\Services;

use App\Contracts\ProcessStarter;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/** Real starter: runs `php artisan …` in the background so it keeps running after the web request ends. */
class SystemProcessStarter implements ProcessStarter
{
    public function startArtisan(array $args, string $logFile): ?int
    {
        $php = (new PhpExecutableFinder)->find(false) ?: 'php';
        $cmd = [$php, base_path('artisan'), ...$args];
        try {
            if (PHP_OS_FAMILY === 'Windows') {
                // Start-Process outlives this request (a Symfony child process would be stopped on destruct).
                $q = fn (string $v) => "'".str_replace("'", "''", $v)."'";
                $ps = '(Start-Process -FilePath '.$q($php).' -ArgumentList '.implode(',', array_map($q, array_slice($cmd, 1)))
                    .' -WorkingDirectory '.$q(base_path()).' -WindowStyle Hidden -RedirectStandardOutput '.$q($logFile).' -PassThru).Id';
                $p = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $ps], base_path(), null, null, 20);
                $p->run();
                $pid = (int) trim($p->getOutput());

                return $pid > 0 ? $pid : null;
            }
            // nohup + & detaches it from this PHP process; echo $! gives back the background PID.
            $line = 'nohup '.implode(' ', array_map('escapeshellarg', $cmd)).' < /dev/null >> '.escapeshellarg($logFile).' 2>&1 & echo $!';
            $p = Process::fromShellCommandline($line, base_path(), null, null, 10);
            $p->run();
            $pid = (int) trim($p->getOutput());

            return $pid > 0 ? $pid : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function isRunning(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $p = Process::fromShellCommandline('tasklist /FI "PID eq '.$pid.'" /NH');
            $p->run();

            return str_contains($p->getOutput(), (string) $pid);
        }

        return is_dir('/proc/'.$pid);
    }
}
