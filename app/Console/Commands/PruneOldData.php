<?php

namespace App\Console\Commands;

use App\Http\Middleware\Idempotency;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Setting;
use App\Models\VisitorPass;
use App\Services\Retention;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Retention rules (Settings → Data and backups). Every period is a setting with a default in Setting::DEFAULTS. */
class PruneOldData extends Command
{
    protected $signature = 'eschool:prune';

    protected $aliases = ['school:prune'];

    protected $description = 'Delete old messages, routine activity-log rows, read notifications and expired visitor passes';

    /** Security events are never pruned by this job. */
    private const ROUTINE = ['created', 'updated', 'deleted'];

    public function handle(): int
    {
        $days = fn (string $key) => max(1, (int) (Setting::get($key) ?: Setting::DEFAULTS[$key]));
        $counts = [
            'messages' => Message::where('created_at', '<', now()->subDays($days('message_retention_days')))->delete(),
            'audit_logs' => AuditLog::whereIn('action', self::ROUTINE)->where('created_at', '<', now()->subDays($days('audit_retention_days')))->delete(),
            'notifications' => DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', now()->subDays($days('notification_retention_days')))->delete(),
            'one_time_keys' => DB::table('idempotency_keys')->where('created_at', '<', now()->subDays(Idempotency::KEEP_DAYS))->delete(),
            'visitor_passes' => VisitorPass::where('expires_at', '<', now()->subDays($days('visitor_pass_retention_days')))->delete(),
        ];
        $retention = app(Retention::class);
        $counts['access_logs'] = $retention->pruneAccessLogs();
        $graduates = $retention->applyGraduates();
        $counts['graduates_minimized'] = $graduates['minimized'];
        $counts['graduates_deleted'] = $graduates['deleted'];
        Log::info('prune.done', $counts);
        $this->info("Access log: {$counts['access_logs']} removed. Graduates: {$counts['graduates_minimized']} reduced to minimum, {$counts['graduates_deleted']} deleted.");
        $this->info("Removed {$counts['messages']} old messages, {$counts['audit_logs']} old activity rows, {$counts['notifications']} read notifications and {$counts['visitor_passes']} expired visitor passes.");

        return self::SUCCESS;
    }
}
