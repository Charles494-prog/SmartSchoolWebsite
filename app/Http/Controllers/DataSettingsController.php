<?php

namespace App\Http\Controllers;

use App\Console\Commands\BackupDatabase;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Sections 1.5 and 1.6: activity log level and retention, backup and message retention. */
class DataSettingsController extends Controller
{
    public function edit()
    {
        $disk = Storage::disk('local');
        $files = collect($disk->files('backups'))->filter(fn ($f) => BackupDatabase::isBackup($f));
        $avg = $files->isEmpty() ? 0 : (int) $files->avg(fn ($f) => $disk->size($f));
        $perDay = AuditLog::where('created_at', '>=', now()->subDays(7))->count() / 7;

        return view('admin.data', [
            'avgBackup' => $avg,
            'backupCount' => $files->count(),
            'logsPerDay' => (int) round($perDay),
            'freeDisk' => @disk_free_space(storage_path()) ?: null,
            's' => fn ($k, $d) => Setting::get($k) ?: $d,
        ]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'audit_level' => 'required|in:all,critical,off',
            'audit_retention_days' => 'required|integer|min:30|max:3650',
            'backup_keep_days' => 'required|integer|min:7|max:730',
            'message_retention_days' => 'required|integer|min:30|max:3650',
        ]);
        foreach ($d as $k => $v) {
            Setting::put($k, (string) $v);
        }
        AuditLog::record('data_settings', null, [], $d, 'Data and backup settings changed');

        return back()->with('ok', 'Saved. Older backups, messages and activity rows are removed each night by these rules.');
    }
}
