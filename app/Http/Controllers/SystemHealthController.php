<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Setting;
use App\Services\BackgroundWorkers;
use App\Services\DbHealthService;
use App\Services\FilePreview;
use App\Support\Heartbeat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Admin: one page with queue, scheduler, disk, backups and database size (same signals as /health, in plain words). */
class SystemHealthController extends Controller
{
    public function index(DbHealthService $db, BackgroundWorkers $workers)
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
                'detail' => $scheduler === null ? __('setup.health_never') : __('setup.health_last_beat', ['ago' => $this->ago($scheduler)]), 'worker' => 'scheduler'],
            ['label' => 'Queue worker', 'ok' => $queue !== null && $queue <= 600 && ! $failed,
                'worker' => 'queue', 'detail' => ($queue === null ? __('setup.health_never') : __('setup.health_last_beat', ['ago' => $this->ago($queue)]))
                    .($pending !== null ? " {$pending} waiting" : '').($failed ? ", {$failed} failed." : ($pending !== null ? '.' : ''))],
            ['label' => 'Backups', 'ok' => $backupHours !== null && $backupHours <= $maxBackup,
                'action' => 'backup', 'detail' => $last ? 'Last good backup '.$last->finished_at->format('M j, Y').' '.ampm($last->finished_at->format('H:i')).' ('.$backupHours.' h ago).' : 'No good backup yet.'],
            ['label' => 'Disk space', 'ok' => $free === null || $total === null || $free / $total > 0.1,
                'detail' => $free !== null ? $this->bytes($free).' free'.($total ? ' of '.$this->bytes($total) : '').'.' : 'Unknown on this server.'],
        ];

        $checks[] = ['label' => __('viewer.health_label'), 'ok' => FilePreview::available(),
            'detail' => FilePreview::available() ? __('viewer.health_ok') : __('viewer.health_missing', ['path' => FilePreview::binary()])];

        if (app()->environment('production') && in_array(config('mail.default'), ['log', 'array'], true)) {
            $checks[] = ['label' => __('setup.health_mail'), 'ok' => false, 'detail' => __('setup.health_mail_log')];
        }

        if (in_array('reverb', BackgroundWorkers::needed(), true)) {
            $up = $workers->isRunning('reverb');
            $checks[] = ['label' => __('setup.health_reverb'), 'ok' => $up, 'worker' => 'reverb', 'detail' => $up ? __('setup.health_running') : __('setup.health_reverb_down')];
        }
        foreach ($checks as &$c) {
            $c['running'] = isset($c['worker']) && $workers->isRunning($c['worker']);
        }
        unset($c);

        return view('admin.system-health', [
            'checks' => $checks,
            'dbSize' => $snapshot->sum('size_bytes') ? $this->bytes($snapshot->sum('size_bytes')) : null,
            'dbRows' => $snapshot->sum('row_count'),
            'dbCheckedAt' => $snapshot->first()?->checked_at,
            'biggest' => $snapshot->take(5),
        ]);
    }

    /** "Start it": starts the scheduler, queue worker or Reverb in the background (never twice). */
    public function start(Request $request, BackgroundWorkers $workers, string $worker)
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_unless(in_array($worker, BackgroundWorkers::needed(), true), 404);
        $result = $workers->start($worker);
        AuditLog::record('worker_start', null, [], ['worker' => $worker, 'result' => $result], 'Started '.$worker.' from System health');

        // Give it a moment to come up so the page can show it as running without a reload.
        if ($result === 'started') {
            for ($i = 0; $i < 15 && ! $workers->isRunning($worker, false); $i++) {
                usleep(200_000);
            }
        }
        $name = __('health.name_'.$worker);

        return response()->json([
            'status' => $result,
            'title' => $result === 'failed' ? null : __('health.started', ['name' => $name]),
            'message' => __('setup.worker_'.$result),
            'detail' => __('setup.health_running'),
        ], $result === 'failed' ? 500 : 200);
    }

    /** "Back up now": runs the same backup as the nightly schedule. */
    public function backup(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $code = Artisan::call('eschool:backup');
        AuditLog::record('backup_run', null, [], ['ok' => $code === 0], 'Backup started from System health');

        return response()->json(['status' => $code === 0 ? 'ok' : 'failed', 'message' => $code === 0 ? __('setup.backup_done') : __('setup.backup_failed')], $code === 0 ? 200 : 500);
    }

    private function ago(int $s): string
    {
        return $s < 120 ? __('setup.ago_seconds', ['n' => $s]) : ($s < 7200 ? __('setup.ago_minutes', ['n' => intdiv($s, 60)]) : __('setup.ago_hours', ['n' => intdiv($s, 3600)]));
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
