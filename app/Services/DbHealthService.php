<?php

namespace App\Services;

use App\Models\ArchiveRun;
use App\Models\DbHealth;
use App\Models\SchoolYear;
use App\Support\School;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Database snapshot (row counts, sizes, missing indexes) and reversible archiving of closed school years. */
class DbHealthService
{
    /** Live table => date column used to pick a school year's rows. */
    public const ARCHIVABLE = ['attendance_records' => 'date', 'audit_logs' => 'created_at'];

    /** Columns the lists and reports filter on (beyond foreign keys), found in the controllers. */
    public const FILTERED = [
        'enrollments' => ['status'],
        'attendance_records' => ['date'],
        'applications' => ['status'],
        'announcements' => ['published_at'],
        'audit_logs' => ['created_at', 'action'],
        'messages' => ['created_at'],
        'payments' => ['is_void'],
        'users' => ['role'],
    ];

    /** Record one snapshot row per table. Returns the rows written. */
    public function snapshot(): int
    {
        $now = now();
        $sizes = $this->sizes();
        $rows = [];
        foreach ($this->tables() as $table) {
            $missing = $this->missingIndexes($table);
            $rows[] = [
                'table_name' => $table,
                'row_count' => DB::table($table)->count(),
                'size_bytes' => $sizes[$table] ?? null,
                'missing_indexes' => $missing ? json_encode($missing) : null,
                'checked_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('db_health')->insert($chunk);
        }
        // Keep 90 days of snapshots.
        DbHealth::where('checked_at', '<', $now->copy()->subDays(90))->delete();
        Log::info('db_health.snapshot', ['tables' => count($rows), 'missing' => collect($rows)->whereNotNull('missing_indexes')->count()]);

        return count($rows);
    }

    /** @return list<string> */
    public function tables(): array
    {
        return collect(Schema::getTables())->pluck('name')
            ->reject(fn ($t) => str_starts_with($t, 'sqlite_'))->sort()->values()->all();
    }

    /**
     * Foreign keys and known filter columns with no index that starts with them.
     *
     * @return list<string>
     */
    public function missingIndexes(string $table): array
    {
        $leading = collect(Schema::getIndexes($table))->map(fn ($i) => $i['columns'][0] ?? null)->filter()->all();
        $wanted = collect(Schema::getForeignKeys($table))->map(fn ($fk) => $fk['columns'][0])
            ->merge(array_filter(self::FILTERED[$table] ?? [], fn ($c) => Schema::hasColumn($table, $c)))
            ->unique();

        return $wanted->reject(fn ($c) => in_array($c, $leading, true))->values()->all();
    }

    /** @return array<string,int> table => bytes (data + indexes); empty where the database cannot tell. */
    private function sizes(): array
    {
        $driver = DB::connection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->selectRaw('TABLE_NAME as t, DATA_LENGTH + INDEX_LENGTH as b')->pluck('b', 't')->map(fn ($b) => (int) $b)->all();
        }
        if ($driver === 'sqlite') {
            try {
                return collect(DB::select('SELECT name AS t, SUM(pgsize) AS b FROM dbstat GROUP BY name'))->pluck('b', 't')->map(fn ($b) => (int) $b)->all();
            } catch (\Throwable) {
                return []; // dbstat not compiled in
            }
        }

        return [];
    }

    /** Latest snapshot, biggest tables first. */
    public function latest()
    {
        $at = DbHealth::max('checked_at');

        return $at ? DbHealth::where('checked_at', $at)->orderByDesc('row_count')->get() : collect();
    }

    /** Closed years (not current, already ended) that still have rows in the live tables. */
    public function archivableYears()
    {
        return SchoolYear::where('is_current', false)->where('ends_on', '<', today())->orderBy('starts_on')->get()
            ->filter(fn ($y) => $this->countFor($y) > 0 && ! ArchiveRun::where('school_year_id', $y->id)->whereNull('restored_at')->exists())
            ->values();
    }

    public function countFor(SchoolYear $year): int
    {
        return collect(self::ARCHIVABLE)->map(fn ($col, $table) => $this->range(DB::table($table), $col, $year)->count())->sum();
    }

    /** Suggest archiving once the school is medium or large and a closed year is still in the live tables. */
    public function shouldSuggest(): bool
    {
        return School::tier() !== 'small' && $this->archivableYears()->isNotEmpty();
    }

    public function archive(SchoolYear $year, ?int $userId = null): ArchiveRun
    {
        if ($year->is_current || $year->ends_on->gte(today())) {
            throw new RuntimeException('Only a school year that has ended can be archived.');
        }

        return DB::transaction(function () use ($year, $userId) {
            $run = ArchiveRun::create(['school_year_id' => $year->id, 'user_id' => $userId, 'counts' => []]);
            $counts = [];
            foreach (self::ARCHIVABLE as $table => $col) {
                $cols = $this->sharedColumns($table);
                $select = $this->range(DB::table($table), $col, $year)->select($cols)->selectRaw('? as archive_run_id', [$run->id]);
                DB::table("{$table}_archive")->insertUsing([...$cols, 'archive_run_id'], $select);
                $counts[$table] = $this->range(DB::table($table), $col, $year)->delete();
            }
            $run->update(['counts' => $counts]);
            Log::info('db_health.archived', ['school_year_id' => $year->id] + $counts);

            return $run;
        });
    }

    public function restore(ArchiveRun $run): void
    {
        if ($run->restored_at) {
            throw new RuntimeException('This archive was already restored.');
        }
        DB::transaction(function () use ($run) {
            foreach (array_keys(self::ARCHIVABLE) as $table) {
                $cols = $this->sharedColumns($table);
                DB::table($table)->insertUsing($cols, DB::table("{$table}_archive")->where('archive_run_id', $run->id)->select($cols));
                DB::table("{$table}_archive")->where('archive_run_id', $run->id)->delete();
            }
            $run->update(['restored_at' => now()]);
        });
        Log::info('db_health.restored', ['archive_run_id' => $run->id]);
    }

    /** Columns present in both the live and the archive table (survives later migrations on the live table). */
    private function sharedColumns(string $table): array
    {
        return array_values(array_intersect(Schema::getColumnListing($table), Schema::getColumnListing("{$table}_archive")));
    }

    private function range($q, string $col, SchoolYear $year)
    {
        $from = Carbon::parse($year->starts_on)->startOfDay();
        $to = Carbon::parse($year->ends_on)->endOfDay();

        return $col === 'date'
            ? $q->whereBetween($col, [$from->toDateString(), $to->toDateString()])
            : $q->whereBetween($col, [$from, $to]);
    }
}
