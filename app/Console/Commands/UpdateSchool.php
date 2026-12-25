<?php

namespace App\Console\Commands;

use App\Models\GradeLevel;
use App\Models\User;
use App\Services\DatabaseSnapshot;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Console\UpCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class UpdateSchool extends Command
{
    private const KEEP = 5;

    private const LEFT_NEW = 3;

    protected $signature = 'eschool:update {--restore : Only put the database back after an update that was cut off}
        {--known= : File that lists the migrations of the earlier program version, used with --restore}
        {--hold : Stay closed after updating, so the update can still be undone until --finish}
        {--finish : Accept a held update and open the school}';

    protected $description = 'Back up the database and bring it up to date with the installed program files, or put it back if that fails';

    public function __construct(private DatabaseSnapshot $snapshot)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        @mkdir($this->folder(), 0775, true);
        $lock = fopen(storage_path('framework/update.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            $this->error('Another update is running. Wait for it to finish and try again.');

            return self::FAILURE;
        }
        try {
            if ($this->option('finish')) {
                $this->finish(false);

                return is_file(self::statePath()) || $this->laravel->isDownForMaintenance() ? self::FAILURE : self::SUCCESS;
            }
            if (! $this->putBackInterrupted()) {
                return self::FAILURE;
            }

            if ($this->option('restore')) {
                return is_file(self::statePath()) || $this->isNewerThanEarlierVersion() ? self::LEFT_NEW : self::SUCCESS;
            }

            return $this->update();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function statePath(): string
    {
        return storage_path('app/private/backups/update-state.json');
    }

    public static function rememberOpened(): void
    {
        $state = is_file(self::statePath()) ? json_decode((string) file_get_contents(self::statePath()), true) : null;
        if (is_array($state) && ($state['backup'] ?? null) !== null) {
            self::writeState(['opened' => true] + $state);
        }
    }

    public static function isHalfUpdated(): bool
    {
        $state = is_file(self::statePath()) ? json_decode((string) file_get_contents(self::statePath()), true) : null;

        if (is_file(self::statePath()) && ! is_array($state)) {
            return app(self::class)->mayBeHalfUpdated();
        }

        return is_array($state) && ($state['backup'] ?? null) !== null && isset($state['target'])
            && array_diff($state['target'], app(Migrator::class)->getRepository()->getRan()) !== [];
    }

    private function update(): int
    {
        $this->callSilent('view:clear');
        try {
            if ($this->isCutOffFirstInstall()) {
                Schema::dropAllTables();
            }
            $empty = Schema::getTables() === [];
            $fresh = $empty || ! Schema::hasTable('migrations') || DB::table('migrations')->doesntExist();
            $pending = $fresh || $this->hasPendingMigrations();
        } catch (Throwable $e) {
            return $this->stopped('The database could not be opened, so nothing was changed.', $e);
        }

        $backup = null;
        if ($pending && ! $fresh) {
            $wasDown = $this->laravel->isDownForMaintenance();
            self::writeState(['was_down' => $wasDown, 'backup' => null, 'target' => $this->migrationNames()]);
            if (! $wasDown) {
                $this->callSilent('down', ['--retry' => 60]);
            }
            $backup = $this->folder().'/before-update-'.now()->format('Ymd-His').'.'.$this->snapshot->extension();
            try {
                $this->snapshot->save($backup);
                self::writeState(['was_down' => $wasDown, 'backup' => basename($backup), 'target' => $this->migrationNames()]);
            } catch (Throwable $e) {
                $this->finish($wasDown);

                return $this->stopped('The database could not be backed up first, so nothing was changed.', $e);
            }
            $this->info('Backup saved: '.$backup);
        }

        if ($pending) {
            try {
                if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
                    throw new RuntimeException('The migrate command did not finish.');
                }
            } catch (Throwable $e) {
                return $this->undo($e, $backup, $empty);
            }
        }

        try {
            if (User::query()->doesntExist() && GradeLevel::query()->doesntExist()) {
                $this->callSilent('db:seed', ['--force' => true]);
            }
        } catch (Throwable $e) {
            return $this->undo($e, $backup, $empty);
        }

        if ($backup) {
            if (! $this->option('hold')) {
                $this->finish($wasDown);
            }
            $this->forgetOldBackups();
        }
        $this->info($pending ? 'The database is up to date.' : 'The database was already up to date.');

        return self::SUCCESS;
    }

    private function undo(Throwable $e, ?string $backup, bool $empty): int
    {
        Log::error('update.failed', ['error' => $e->getMessage()]);
        if ($backup === null) {
            if ($empty) {
                rescue(fn () => Schema::dropAllTables());
            }

            return $this->stopped('The database could not be prepared.', $e);
        }
        try {
            $this->snapshot->restore($backup);
        } catch (Throwable $restore) {
            $this->error('The update failed and the database could not be put back automatically. Do not use the system yet. Your backup is safe here: '.$backup);

            return $this->stopped('Reason: '.$restore->getMessage(), $e);
        }
        @unlink(self::statePath());

        return $this->stopped('The update failed. The database was put back exactly as it was before the update.', $e);
    }

    private function putBackInterrupted(): bool
    {
        $state = is_file(self::statePath()) ? json_decode((string) file_get_contents(self::statePath()), true) : null;
        if (! is_array($state)) {
            if (is_file(self::statePath()) && $this->mayBeHalfUpdated()) {
                $this->callSilent('down', ['--retry' => 60]);
                $this->error('An earlier update was cut off and its notes are damaged, so the school stays closed. Your backups are safe here: '.$this->folder().'. Please ask your SmartSchool contact to put the right backup back.');

                return false;
            }
            @unlink(self::statePath());

            return true;
        }
        $isClosed = $this->laravel->isDownForMaintenance();
        $isOpen = ! $isClosed || ($state['opened'] ?? false);
        if ($state['backup'] !== null && (! $isOpen || self::isHalfUpdated())) {
            $backup = $this->folder().'/'.basename($state['backup']);
            try {
                if ($isOpen) {
                    $this->callSilent('down', ['--retry' => 60]);
                }
                $this->saveCopy($isOpen);
                $this->snapshot->restore($backup);
            } catch (Throwable $e) {
                $this->error('An earlier update was cut off and the database could not be put back. Do not use the system yet. Your backup is safe here: '.$backup);
                $this->stopped('Nothing else was changed.', $e);

                return false;
            }
            $this->warn('An earlier update was cut off. The database was put back as it was before that update.');
        } elseif ($state['backup'] !== null) {
            $this->warn('An earlier update was cut off, but the system was opened again since then, so the database was left as it is. The backup is still here: '.$this->folder().'/'.basename($state['backup']));
            if ($this->option('restore') || $this->option('hold')) {
                return true;
            }
            $state['was_down'] = $isClosed;
        }
        $this->finish($state['was_down']);

        return true;
    }

    private function saveCopy(bool $required): void
    {
        $copy = $this->folder().'/after-cut-off-'.now()->format('Ymd-His').'.'.$this->snapshot->extension();
        try {
            $this->snapshot->save($copy);
            $this->warn('A copy of the records as they were before that was saved: '.$copy);
        } catch (Throwable $e) {
            if ($required) {
                throw $e;
            }
            $this->warn('The unfinished database could not be copied first.');
        }
    }

    private function isCutOffFirstInstall(): bool
    {
        return DB::getDriverName() === 'sqlite'
            && Schema::hasTable('migrations')
            && $this->hasPendingMigrations()
            && (! Schema::hasTable('users') || DB::table('users')->doesntExist())
            && (! Schema::hasTable('grade_levels') || DB::table('grade_levels')->doesntExist())
            && (! Schema::hasTable('students') || DB::table('students')->doesntExist());
    }

    private function mayBeHalfUpdated(): bool
    {
        return (glob($this->folder().'/before-update-*') ?: []) !== [] && $this->hasPendingMigrations();
    }

    private function hasPendingMigrations(): bool
    {
        return array_diff($this->migrationNames(), app(Migrator::class)->getRepository()->getRan()) !== [];
    }

    private function isNewerThanEarlierVersion(): bool
    {
        $list = (string) $this->option('known');
        if ($list === '' || ! is_file($list) || ! Schema::hasTable('migrations')) {
            return false;
        }
        $known = array_map(fn ($file) => basename(trim($file), '.php'), file($list));
        $new = array_diff($this->migrationNames(), $known);

        return array_intersect($new, $this->laravel->make(Migrator::class)->getRepository()->getRan()) !== [];
    }

    private function migrationNames(): array
    {
        $migrator = app(Migrator::class);

        return array_keys($migrator->getMigrationFiles(array_merge($migrator->paths(), [database_path('migrations')])));
    }

    private static function writeState(array $state): void
    {
        $part = self::statePath().'.part';
        $file = fopen($part, 'w');
        fwrite($file, json_encode($state));
        fflush($file);
        fsync($file);
        fclose($file);
        rename($part, self::statePath());
    }

    private function finish(bool $wasDown): void
    {
        if (! $wasDown) {
            $this->callSilent(UpCommand::class);
        }
        @unlink(self::statePath());
    }

    private function forgetOldBackups(): void
    {
        $files = glob($this->folder().'/before-update-*') ?: [];
        rsort($files);
        array_map('unlink', array_slice($files, self::KEEP));
    }

    private function folder(): string
    {
        return storage_path('app/private/backups');
    }

    private function stopped(string $message, Throwable $e): int
    {
        $this->error($message);
        $this->line('Technical detail: '.mb_substr($e->getMessage(), 0, 500));

        return self::FAILURE;
    }
}
