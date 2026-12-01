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

        $wait = $pending !== null ? ' '.__('health.waiting', ['count' => $pending]) : '';
        $wait .= $failed ? ', '.__('health.failed', ['count' => $failed]).'.' : ($pending !== null ? '.' : '');
        $checks = [
            ['label' => __('health.scheduler'), 'ok' => $scheduler !== null && $scheduler <= 180,
                'detail' => $scheduler === null ? __('health.scheduler_never') : __('health.last_beat', ['ago' => $this->ago($scheduler)])],
            ['label' => __('health.queue'), 'ok' => $queue !== null && $queue <= 600 && ! $failed,
                'detail' => ($queue === null ? __('health.queue_never') : __('health.last_beat', ['ago' => $this->ago($queue)])).$wait],
            ['label' => __('health.backups'), 'ok' => $backupHours !== null && $backupHours <= $maxBackup,
                'detail' => $last ? __('health.last_backup', ['when' => $last->finished_at->format('M j, Y').' '.ampm($last->finished_at->format('H:i')), 'hours' => $backupHours]) : __('health.no_backup')],
            ['label' => __('health.disk'), 'ok' => $free === null || $total === null || $free / $total > 0.1,
                'detail' => $free !== null ? ($total ? __('health.free_of', ['free' => $this->bytes($free), 'total' => $this->bytes($total)]) : __('health.free', ['free' => $this->bytes($free)])).'.' : __('health.disk_unknown')],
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
        return $s < 120 ? trans_choice('health.seconds_ago', $s, ['count' => $s])
            : ($s < 7200 ? trans_choice('health.minutes_ago', intdiv($s, 60), ['count' => intdiv($s, 60)]) : trans_choice('health.hours_ago', intdiv($s, 3600), ['count' => intdiv($s, 3600)]));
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
