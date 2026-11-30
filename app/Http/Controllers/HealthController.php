<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Models\Setting;
use App\Support\Heartbeat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Uptime check for monitors and the LAN launcher. Reveals no internals.
 * database/storage failing = 503. Backup age and heartbeats are reported as warnings (still 200),
 * so a missed backup is visible without taking the site "down" in a monitor.
 */
class HealthController extends Controller
{
    public function show()
    {
        $checks = ['database' => false, 'storage' => false];
        try {
            DB::select('select 1');
            $checks['database'] = true;
        } catch (Throwable) {
        }
        try {
            $checks['storage'] = Storage::disk('local')->put('.health', (string) time());
        } catch (Throwable) {
        }
        $ok = ! in_array(false, $checks, true);

        $info = ['backup_age_hours' => null, 'scheduler_seconds_ago' => Heartbeat::age('scheduler'), 'queue_seconds_ago' => Heartbeat::age('queue')];
        $warnings = [];
        if ($checks['database']) {
            try {
                $last = Backup::lastGood();
                $info['backup_age_hours'] = $last ? (int) $last->finished_at->diffInHours(now()) : null;
                $max = (int) (Setting::get('backup_max_age_hours') ?: 36);
                if ($info['backup_age_hours'] === null || $info['backup_age_hours'] > $max) {
                    $warnings[] = 'backup_stale';
                }
            } catch (Throwable) {
                $warnings[] = 'backup_unknown';
            }
        }
        if ($info['scheduler_seconds_ago'] === null || $info['scheduler_seconds_ago'] > 180) {
            $warnings[] = 'scheduler_stale';
        }
        if ($info['queue_seconds_ago'] === null || $info['queue_seconds_ago'] > 600) {
            $warnings[] = 'queue_stale';
        }

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',
            'checks' => $checks,
            'info' => $info,
            'warnings' => $warnings,
            'time' => now()->toIso8601String(),
        ], $ok ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
