<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * Backs up the database (mysqldump/mariadb-dump, or a SQLite snapshot) plus uploaded files into one
 * AES-256 encrypted zip in storage/app/private/backups, records it in `backups` and keeps the newest N.
 */
class BackupDatabase extends Command
{
    protected $signature = 'eschool:backup {--keep= : How many backups to keep} {--no-uploads : Database only} {--password : Print the archive password and exit}';

    protected $aliases = ['school:backup'];

    protected $description = 'Back up the database and uploads into an encrypted zip and keep the newest N backups';

    /** Folders (on the local disk) that are never copied into a backup. */
    private const SKIP = ['backups'];

    public function handle(): int
    {
        if ($this->option('password')) {
            $this->line(self::password());

            return self::SUCCESS;
        }
        $disk = Storage::disk('local');
        $disk->makeDirectory('backups');
        $stamp = now()->format('Ymd-His');
        $name = 'backup-'.$stamp.'.zip';
        $backup = Backup::create(['status' => 'running', 'started_by' => auth()->id(), 'includes_uploads' => ! $this->option('no-uploads')]);
        $dump = $disk->path('backups/.tmp-'.$stamp);

        try {
            $dbFile = $this->dumpDatabase($dump);
            $zip = new ZipArchive;
            if ($zip->open($disk->path('backups/'.$name), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup archive.');
            }
            $zip->setPassword(self::password());
            $entries = [$dbFile];
            $zip->addFile($dump, $dbFile);
            if (! $this->option('no-uploads')) {
                $entries = array_merge($entries, $this->addUploads($zip));
            }
            foreach ($entries as $entry) {
                $zip->setEncryptionName($entry, ZipArchive::EM_AES_256);
            }
            if (! $zip->close()) {
                throw new RuntimeException('Could not finish the backup archive.');
            }
            $path = $disk->path('backups/'.$name);
            $backup->update(['file' => $name, 'status' => 'ok', 'size' => filesize($path), 'checksum' => hash_file('sha256', $path), 'finished_at' => now()]);
        } catch (Throwable $e) {
            $disk->delete('backups/'.$name);
            $backup->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250), 'finished_at' => now()]);
            Log::error('backup.failed', ['backup_id' => $backup->id, 'error' => $e->getMessage()]);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            @unlink($dump);
        }

        $this->rotate((int) ($this->option('keep') ?: Setting::get('backup_keep_days') ?: 365));
        AuditLog::record('backup', $backup, [], ['file' => $name, 'size' => $backup->size], 'Backup created');
        Log::info('backup.ok', ['backup_id' => $backup->id, 'file' => $name, 'size' => $backup->size]);
        $this->info("Backup saved: $name");

        return self::SUCCESS;
    }

    /** Writes the database dump to $target and returns the name it gets inside the zip. */
    private function dumpDatabase(string $target): string
    {
        $c = config('database.connections.'.config('database.default'));
        if ($c['driver'] === 'sqlite') {
            if ($c['database'] === ':memory:') {
                return $this->sqliteSqlDump($target); // tests / throwaway databases
            }
            try {
                // VACUUM INTO writes a consistent snapshot even while people are using the app.
                (new \PDO('sqlite:'.$c['database']))->prepare('VACUUM INTO ?')->execute([$target]);
            } catch (Throwable) {
                @unlink($target);
                if (! copy($c['database'], $target)) {
                    throw new RuntimeException('Could not copy the database file.');
                }
            }

            return 'database.sqlite';
        }
        $bin = trim((string) shell_exec('command -v mariadb-dump || command -v mysqldump')) ?: 'mysqldump';
        $p = new Process([$bin, '--single-transaction', '--routines', '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username'], '--result-file='.$target, $c['database']], null, ['MYSQL_PWD' => (string) $c['password']], null, 900);
        $p->run();
        if (! $p->isSuccessful()) {
            throw new RuntimeException(trim($p->getErrorOutput()) ?: 'Database dump failed.');
        }

        return 'database.sql';
    }

    /** Plain SQL dump of a SQLite connection (schema + rows), used when there is no file to snapshot. */
    private function sqliteSqlDump(string $target): string
    {
        $pdo = DB::connection()->getPdo();
        $out = fopen($target, 'w');
        foreach (DB::select("select name, sql from sqlite_master where type = 'table' and name not like 'sqlite_%'") as $t) {
            fwrite($out, $t->sql.";\n");
            foreach (DB::table($t->name)->cursor() as $row) {
                $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $row);
                fwrite($out, 'INSERT INTO "'.$t->name.'" VALUES ('.implode(',', $vals).");\n");
            }
        }
        fclose($out);

        return 'database.sql';
    }

    /** Adds uploaded files from the local (private) and public disks, except the backups folder itself. */
    private function addUploads(ZipArchive $zip): array
    {
        $added = [];
        foreach (['local', 'public'] as $name) {
            $disk = Storage::disk($name);
            foreach ($disk->allFiles() as $rel) {
                if (str_starts_with(basename($rel), '.') || collect(self::SKIP)->contains(fn ($s) => str_starts_with($rel, $s.'/'))) {
                    continue;
                }
                $zip->addFile($disk->path($rel), 'uploads/'.$name.'/'.$rel);
                $added[] = 'uploads/'.$name.'/'.$rel;
            }
        }

        return $added;
    }

    /** Keep the newest $keep good backups; delete older files and their rows. */
    private function rotate(int $keep): void
    {
        $keep = max(1, $keep);
        Backup::where('status', 'ok')->orderByDesc('id')->skip($keep)->take(PHP_INT_MAX)->get()->each(function (Backup $b) {
            Storage::disk('local')->delete($b->path());
            $b->delete();
        });
        Backup::where('status', 'failed')->where('created_at', '<', now()->subDays(30))->delete();
    }

    /** Archive password, derived from APP_KEY so it is never stored. Losing APP_KEY means losing access. */
    public static function password(): string
    {
        return hash_hmac('sha256', 'smartschool-backup', (string) config('app.key'));
    }

    /** Legacy helper: is this backup file intact (old .gz files used a .sha256 sidecar)? */
    public static function verify(string $file): ?bool
    {
        $disk = Storage::disk('local');
        if ($b = Backup::where('file', basename($file))->first()) {
            return $b->intact();
        }
        if (! $disk->exists($file.'.sha256')) {
            return null;
        }

        return hash_equals(trim((string) $disk->get($file.'.sha256')), hash_file('sha256', $disk->path($file)));
    }

    /** Backup files: encrypted zips, plus older MySQL/MariaDB dumps (.sql.gz) or SQLite snapshots (.sqlite.gz). */
    public static function isBackup(string $file): bool
    {
        return (bool) preg_match('/^backup-[\w\-]+\.(zip|sql\.gz|sqlite\.gz)$/', basename($file));
    }
}
