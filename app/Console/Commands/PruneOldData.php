<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Setting;
use Illuminate\Console\Command;

/** Retention rules (Settings → Data and backups): old messages and routine activity log rows are removed. */
class PruneOldData extends Command
{
    protected $signature = 'school:prune';

    protected $description = 'Delete messages and routine activity-log rows older than the retention settings';

    /** Security events are never pruned by this job. */
    private const ROUTINE = ['created', 'updated', 'deleted'];

    public function handle(): int
    {
        $msgDays = (int) (Setting::get('message_retention_days') ?: 365);
        $logDays = (int) (Setting::get('audit_retention_days') ?: 730);
        $m = Message::where('created_at', '<', now()->subDays($msgDays))->delete();
        $l = AuditLog::whereIn('action', self::ROUTINE)->where('created_at', '<', now()->subDays($logDays))->delete();
        $this->info("Removed $m old messages and $l old activity rows.");

        return self::SUCCESS;
    }
}
