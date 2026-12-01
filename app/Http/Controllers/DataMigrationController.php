<?php

namespace App\Http\Controllers;

use App\Jobs\ExportData;
use App\Models\AuditLog;
use App\Models\DataExport;
use App\Services\DataMigration;
use App\Services\MigrationError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** Phase 14: Settings → Data and backups → Migrate data (admin only; routes use role:admin). */
class DataMigrationController extends Controller
{
    public function index()
    {
        $exports = DataExport::with('user')->latest('id')->limit(10)->get();
        $links = $exports->filter->downloadable()->mapWithKeys(fn ($e) => [$e->id => URL::temporarySignedRoute('data-migrate.download', $e->expires_at, $e)]);

        return view('admin.migrate', ['exports' => $exports, 'links' => $links, 'scopes' => array_keys(DataMigration::SCOPES), 'preview' => session('migrate_preview')]);
    }

    public function export(Request $request)
    {
        $data = $request->validate([
            'password' => 'required|current_password',
            'scopes' => 'required|array|min:1',
            'scopes.*' => ['string', Rule::in(array_keys(DataMigration::SCOPES))],
            'include_hashes' => 'nullable|boolean',
            'passphrase' => 'nullable|string|min:10|max:200|confirmed',
            'dpa' => 'accepted',
        ]);
        $export = DataExport::create([
            'user_id' => $request->user()->id,
            'scopes' => array_values(array_unique($data['scopes'])),
            'include_hashes' => (bool) ($data['include_hashes'] ?? false),
            'encrypted' => ! empty($data['passphrase']),
        ]);
        ExportData::dispatch($export->id, empty($data['passphrase']) ? null : Crypt::encryptString($data['passphrase']));

        return back()->with('ok', __('migrate.export_started'));
    }

    public function download(Request $request, DataExport $export)
    {
        abort_unless($export->downloadable() && Storage::disk('local')->exists($export->path()), 404);
        AuditLog::record('download', $export, [], ['file' => $export->file], 'Data export downloaded');
        Log::warning('data.export_download', ['export_id' => $export->id, 'user_id' => $request->user()->id]);
        $path = Storage::disk('local')->path($export->path());

        return response()->streamDownload(function () use ($path) {
            $h = fopen($path, 'rb');
            while (! feof($h)) {
                echo fread($h, 65536);
            }
            fclose($h);
        }, $export->file, ['Content-Type' => 'application/octet-stream']);
    }

    /** Dry run: parse + plan, nothing written. The parsed file is kept privately for the apply step. */
    public function preview(Request $request, DataMigration $migration)
    {
        $data = $request->validate([
            'file' => 'required|file|max:'.(DataMigration::MAX_BYTES / 1024),
            'passphrase' => 'nullable|string|max:200',
            'conflict' => 'required|in:skip,replace',
        ]);
        try {
            $parsed = $migration->load((string) file_get_contents($data['file']->getRealPath()), $data['passphrase'] ?? null);
            $report = $migration->run($parsed, $data['conflict'], false);
        } catch (MigrationError $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $token = Str::random(40);
        Storage::disk('local')->put('imports/'.$token.'.json', Crypt::encryptString(json_encode($parsed)));
        session(['migrate_preview' => ['token' => $token, 'conflict' => $data['conflict'], 'report' => $report, 'meta' => $parsed['meta']]]);

        return back();
    }

    public function apply(Request $request, DataMigration $migration)
    {
        $data = $request->validate(['token' => 'required|string|size:40|alpha_num', 'conflict' => 'required|in:skip,replace']);
        $preview = session('migrate_preview');
        abort_unless($preview && hash_equals($preview['token'], $data['token']), 419);
        $file = 'imports/'.$data['token'].'.json';
        abort_unless(Storage::disk('local')->exists($file), 404);
        $parsed = json_decode(Crypt::decryptString(Storage::disk('local')->get($file)), true);

        if (Artisan::call('eschool:backup', ['--no-uploads' => true]) !== 0) {
            return back()->withErrors(['file' => __('migrate.err_backup')]);
        }
        try {
            $report = DB::transaction(fn () => $migration->run($parsed, $data['conflict'], true));
        } catch (Throwable $e) {
            Log::error('data.import_failed', ['user_id' => $request->user()->id, 'error' => $e->getMessage()]);
            AuditLog::record('import_failed', null, [], ['error' => mb_substr($e->getMessage(), 0, 200)], 'Data import rolled back');

            return back()->withErrors(['file' => __('migrate.err_rolled_back')]);
        } finally {
            Storage::disk('local')->delete($file);
            session()->forget('migrate_preview');
        }
        $summary = collect($report)->map(fn ($r) => array_intersect_key($r, array_flip(['new', 'replaced', 'skipped', 'missing_link'])))->all();
        AuditLog::record('import', null, [], ['conflict' => $data['conflict'], 'tables' => $summary], 'Data imported');
        Log::warning('data.import', ['user_id' => $request->user()->id, 'tables' => $summary]);

        return back()->with('ok', __('migrate.import_done'));
    }
}
