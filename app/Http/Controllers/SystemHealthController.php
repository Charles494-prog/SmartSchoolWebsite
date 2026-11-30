<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Models\Setting;
use App\Services\DbHealthService;
use App\Support\Heartbeat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Admin: one page with queue, scheduler, disk, backups and database size (same signals as /health, in plain words). */
class SystemHealthController extends Controller
{
    public function index(DbHealthService $db)
    {
        $scheduler = Heartbeat::age('scheduler');
        $queue = Heartbeat::age('queue');
        $pending = $failed = null;
        try {
            $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;
            $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null;
        } catch (Throwable) {
        }
        $free = @disk_free_space(storage_path()) ?: null;
        $total = @disk_total_space(storage_path()) ?: null;
        $last = Backup::lastGood();
        $backupHours = $last ? (int) $last->finished_at->diffInHours(now()) : null;
        $maxBackup = (int) (Setting::get('backup_max_age_hours') ?: 36);
        $snapshot = $db->latest();

        $checks = [
            ['label' => 'Scheduler', 'ok' => $scheduler !== null && $scheduler <= 180,
                'detail' => $scheduler === null ? 'Never seen. Start the scheduler (php artisan schedule:work).' : 'Last beat '.$this->ago($scheduler).'.'],
            ['label' => 'Queue worker', 'ok' => $queue !== null && $queue <= 600 && ! $failed,
                'detail' => ($queue === null ? 'Never seen. Start the queue worker.' : 'Last beat '.$this->ago($queue).'.')
                    .($pending !== null ? " {$pending} waiting" : '').($failed ? ", {$failed} failed." : ($pending !== null ? '.' : ''))],
            ['label' => 'Backups', 'ok' => $backupHours !== null && $backupHours <= $maxBackup,
                'detail' => $last ? 'Last good backup '.$last->finished_at->format('M j, Y').' '.ampm($last->finished_at->format('H:i')).' ('.$backupHours.' h ago).' : 'No good backup yet.'],
            ['label' => 'Disk space', 'ok' => $free === null || $total === null || $free / $total > 0.1,
                'detail' => $free !== null ? $this->bytes($free).' free'.($total ? ' of '.$this->bytes($total) : '').'.' : 'Unknown on this server.'],
        ];

        return view('admin.system-health', [
            'checks' => $checks,
            'dbSize' => $snapshot->sum('size_bytes') ? $this->bytes($snapshot->sum('size_bytes')) : null,
            'dbRows' => $snapshot->sum('row_count'),
            'dbCheckedAt' => $snapshot->first()?->checked_at,
            'biggest' => $snapshot->take(5),
        ]);
    }

    private function ago(int $s): string
    {
        return $s < 120 ? $s.' seconds ago' : ($s < 7200 ? intdiv($s, 60).' minutes ago' : intdiv($s, 3600).' hours ago');
    }

    private function bytes(float|int $b): string
    {
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < 4) {
            $b /= 1024;
            $i++;
        }

        return round($b, 1).' '.$u[$i];
    }
}
