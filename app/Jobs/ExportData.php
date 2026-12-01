<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\DataExport;
use App\Services\DataMigration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Builds a scoped data export in the background. The passphrase travels encrypted with APP_KEY. */
class ExportData implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $exportId, public ?string $encryptedPassphrase = null) {}

    public function handle(DataMigration $migration): void
    {
        $export = DataExport::findOrFail($this->exportId);
        $export->update(['status' => 'running']);
        try {
            $pass = $this->encryptedPassphrase ? Crypt::decryptString($this->encryptedPassphrase) : null;
            [$name, $counts] = $migration->export($export, $pass);
            $path = Storage::disk('local')->path('exports/'.$name);
            $export->update(['status' => 'ok', 'file' => $name, 'counts' => $counts, 'size' => filesize($path), 'checksum' => hash_file('sha256', $path), 'expires_at' => now()->addHours(24)]);
            AuditLog::record('export', $export, [], ['scopes' => $export->scopes, 'include_hashes' => $export->include_hashes, 'encrypted' => $export->encrypted], 'Data export created');
            Log::warning('data.export', ['export_id' => $export->id, 'user_id' => $export->user_id, 'scopes' => $export->scopes]);
        } catch (Throwable $e) {
            $export->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
            Log::error('data.export_failed', ['export_id' => $export->id, 'error' => $e->getMessage()]);
        }
    }
}
