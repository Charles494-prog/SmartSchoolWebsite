<?php

namespace App\Services;

use App\Models\DataExport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Phase 14: moving school data between E-Skwela installs as a scoped .sql file.
 *
 * Export writes plain INSERT statements for whitelisted tables/columns only (never secrets, tokens or
 * encrypted credentials; password hashes only when asked). Import NEVER runs the file as SQL: it parses
 * every statement, accepts only INSERTs into known tables/columns, remaps IDs and writes through the
 * query builder (parameterized) inside one transaction.
 */
class DataMigration
{
    public const SCHEMA_VERSION = 1;

    public const MAX_BYTES = 50 * 1024 * 1024;

    public const MAX_ROWS = 200000;

    private const ENC_MAGIC = "ESKWELA-ENC1\n";

    /** scope => tables, in import order (parents before children). */
    public const SCOPES = [
        'configuration' => ['school_years', 'departments', 'grade_levels', 'subjects', 'sections'],
        'accounts' => ['users'],
        'students' => ['students', 'guardians', 'guardian_student', 'enrollments'],
        'employees' => ['employees'],
    ];

    /** Import order across scopes: accounts first so user_id/adviser_id links can be remapped. */
    public const ORDER = ['users', 'school_years', 'departments', 'grade_levels', 'subjects', 'sections', 'students', 'guardians', 'guardian_student', 'enrollments', 'employees'];

    /** Columns that never leave the server (secrets, tokens, session data). */
    public const NEVER = [
        'users' => ['remember_token', 'sessions_revoked_at'],
        'students' => ['qr_token'],
    ];

    /** Password hashes: only exported when the admin ticks the box. */
    public const HASHES = ['users' => ['password']];

    /** Foreign keys: column => referenced table. */
    public const FKS = [
        'users' => [],
        'school_years' => [],
        'departments' => ['parent_id' => 'departments', 'head_id' => 'users'],
        'grade_levels' => ['next_grade_level_id' => 'grade_levels'],
        'subjects' => ['grade_level_id' => 'grade_levels', 'department_id' => 'departments', 'deleted_by' => 'users'],
        'sections' => ['grade_level_id' => 'grade_levels', 'school_year_id' => 'school_years', 'adviser_id' => 'users', 'deleted_by' => 'users'],
        'students' => ['user_id' => 'users'],
        'guardians' => ['user_id' => 'users'],
        'guardian_student' => ['guardian_id' => 'guardians', 'student_id' => 'students'],
        'enrollments' => ['student_id' => 'students', 'school_year_id' => 'school_years', 'grade_level_id' => 'grade_levels', 'section_id' => 'sections'],
        'employees' => ['user_id' => 'users'],
    ];

    /** Required links: a row whose link cannot be resolved is skipped (others become NULL). */
    public const REQUIRED_FKS = [
        'subjects' => ['grade_level_id'],
        'sections' => ['grade_level_id', 'school_year_id'],
        'guardian_student' => ['guardian_id', 'student_id'],
        'enrollments' => ['student_id', 'school_year_id', 'grade_level_id'],
    ];

    /** Natural keys used to find the "same" record on this install (after FK remapping). */
    public const KEYS = [
        'users' => ['email'],
        'school_years' => ['name'],
        'departments' => ['name'],
        'grade_levels' => ['name'],
        'subjects' => ['code', 'grade_level_id'],
        'sections' => ['name', 'school_year_id'],
        'students' => ['student_no'],
        'guardians' => ['name', 'phone'],
        'guardian_student' => ['guardian_id', 'student_id'],
        'enrollments' => ['student_id', 'school_year_id'],
        'employees' => ['employee_no'],
    ];

    public static function tables(array $scopes): array
    {
        $wanted = collect($scopes)->flatMap(fn ($s) => self::SCOPES[$s] ?? [])->all();

        return array_values(array_filter(self::ORDER, fn ($t) => in_array($t, $wanted, true)));
    }

    /** Columns that may be exported/imported for a table on this install. */
    public static function columns(string $table, bool $withHashes = false): array
    {
        $deny = array_merge(self::NEVER[$table] ?? [], $withHashes ? [] : (self::HASHES[$table] ?? []));

        return array_values(array_diff(Schema::getColumnListing($table), $deny));
    }

    public static function latestMigration(): string
    {
        return (string) DB::table('migrations')->max('migration');
    }

    // ------------------------------------------------------------------ export

    /** Writes the export file and returns [relative path, counts]. */
    public function export(DataExport $export, ?string $passphrase = null): array
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('exports');
        $base = 'eskwela-data-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6));
        $tmp = $disk->path('exports/.'.$base.'.tmp');
        $out = fopen($tmp, 'w');
        $meta = [
            'schema_version' => self::SCHEMA_VERSION,
            'app' => config('app.name'),
            'migration' => self::latestMigration(),
            'created_at' => now()->toIso8601String(),
            'scopes' => array_values($export->scopes),
            'include_hashes' => $export->include_hashes,
        ];
        fwrite($out, "-- E-Skwela data export. Personal data of minors (RA 10173): keep this file private.\n");
        fwrite($out, '-- @meta '.json_encode($meta, JSON_UNESCAPED_SLASHES)."\n");
        $counts = [];
        foreach (self::tables($export->scopes) as $table) {
            $cols = self::columns($table, $export->include_hashes);
            $counts[$table] = 0;
            $list = implode(', ', array_map(fn ($c) => '`'.$c.'`', $cols));
            foreach (DB::table($table)->select($cols)->orderBy('id')->cursor() as $row) {
                $vals = array_map([$this, 'literal'], array_values((array) $row));
                fwrite($out, "INSERT INTO `$table` ($list) VALUES (".implode(', ', $vals).");\n");
                $counts[$table]++;
            }
        }
        fclose($out);
        try {
            if ($passphrase !== null && $passphrase !== '') {
                $name = $base.'.sql.enc';
                file_put_contents($disk->path('exports/'.$name), self::encrypt((string) file_get_contents($tmp), $passphrase));
            } else {
                $name = $base.'.sql';
                rename($tmp, $disk->path('exports/'.$name));
            }
        } finally {
            @unlink($tmp);
        }

        return [$name, $counts];
    }

    private function literal(mixed $v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }

        return "'".str_replace(['\\', "'", "\0"], ['\\\\', "''", '\\0'], (string) $v)."'";
    }

    public static function encrypt(string $plain, string $passphrase): string
    {
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $key = hash_pbkdf2('sha256', $passphrase, $salt, 200000, 32, true);
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        return self::ENC_MAGIC.base64_encode($salt.$iv.$tag.$ct);
    }

    public static function isEncrypted(string $content): bool
    {
        return str_starts_with($content, self::ENC_MAGIC);
    }

    public static function decrypt(string $content, string $passphrase): string
    {
        $raw = base64_decode(substr($content, strlen(self::ENC_MAGIC)), true);
        if ($raw === false || strlen($raw) < 45) {
            throw new MigrationError(__('migrate.err_corrupt'));
        }
        $key = hash_pbkdf2('sha256', $passphrase, substr($raw, 0, 16), 200000, 32, true);
        $plain = openssl_decrypt(substr($raw, 44), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 16, 12), substr($raw, 28, 16));
        if ($plain === false) {
            throw new MigrationError(__('migrate.err_passphrase'));
        }

        return $plain;
    }

    // ------------------------------------------------------------------ import: parse

    /**
     * Parses an export file into ['meta' => [...], 'rows' => [table => [row, ...]]].
     * Throws MigrationError for anything that is not an INSERT into a known table/column.
     */
    public function parse(string $sql): array
    {
        if (strlen($sql) > self::MAX_BYTES) {
            throw new MigrationError(__('migrate.err_too_big'));
        }
        $meta = null;
        if (preg_match('/^-- @meta (\{.*\})$/m', $sql, $m)) {
            $meta = json_decode($m[1], true);
        }
        if (! is_array($meta) || ! isset($meta['schema_version'])) {
            throw new MigrationError(__('migrate.err_not_export'));
        }
        if ((int) $meta['schema_version'] !== self::SCHEMA_VERSION) {
            throw new MigrationError(__('migrate.err_version', ['v' => (int) $meta['schema_version']]));
        }
        if (! empty($meta['migration']) && strcmp((string) $meta['migration'], self::latestMigration()) > 0) {
            throw new MigrationError(__('migrate.err_newer'));
        }

        $known = array_flip(self::ORDER);
        $allowedCols = [];
        $rows = [];
        $total = 0;
        $n = strlen($sql);
        $i = 0;
        $stmt = 0;
        while (true) {
            $i = $this->skipSpace($sql, $i, $n);
            if ($i >= $n) {
                break;
            }
            $stmt++;
            if (! preg_match('/\GINSERT\s+INTO\s+/Ai', $sql, $m, 0, $i)) {
                throw new MigrationError(__('migrate.err_statement', ['n' => $stmt]));
            }
            $i += strlen($m[0]);
            [$table, $i] = $this->identifier($sql, $i, $stmt);
            if (! isset($known[$table])) {
                throw new MigrationError(__('migrate.err_table', ['table' => Str::limit($table, 40), 'n' => $stmt]));
            }
            $allowedCols[$table] ??= array_flip(self::columns($table, true));
            $i = $this->expect($sql, $this->skipSpace($sql, $i, $n), '(', $stmt);
            $cols = [];
            while (true) {
                [$col, $i] = $this->identifier($sql, $this->skipSpace($sql, $i, $n), $stmt);
                if (! isset($allowedCols[$table][$col])) {
                    throw new MigrationError(__('migrate.err_column', ['table' => $table, 'column' => Str::limit($col, 40), 'n' => $stmt]));
                }
                $cols[] = $col;
                $i = $this->skipSpace($sql, $i, $n);
                if (($sql[$i] ?? '') === ',') {
                    $i++;

                    continue;
                }
                $i = $this->expect($sql, $i, ')', $stmt);
                break;
            }
            if (count($cols) !== count(array_unique($cols)) || ! in_array('id', $cols, true)) {
                throw new MigrationError(__('migrate.err_statement', ['n' => $stmt]));
            }
            $i = $this->skipSpace($sql, $i, $n);
            if (! preg_match('/\GVALUES\s*/Ai', $sql, $m, 0, $i)) {
                throw new MigrationError(__('migrate.err_statement', ['n' => $stmt]));
            }
            $i += strlen($m[0]);
            while (true) {
                $i = $this->expect($sql, $this->skipSpace($sql, $i, $n), '(', $stmt);
                $vals = [];
                while (true) {
                    [$v, $i] = $this->value($sql, $this->skipSpace($sql, $i, $n), $stmt);
                    $vals[] = $v;
                    $i = $this->skipSpace($sql, $i, $n);
                    if (($sql[$i] ?? '') === ',') {
                        $i++;

                        continue;
                    }
                    $i = $this->expect($sql, $i, ')', $stmt);
                    break;
                }
                if (count($vals) !== count($cols)) {
                    throw new MigrationError(__('migrate.err_statement', ['n' => $stmt]));
                }
                $rows[$table][] = array_combine($cols, $vals);
                if (++$total > self::MAX_ROWS) {
                    throw new MigrationError(__('migrate.err_too_big'));
                }
                $i = $this->skipSpace($sql, $i, $n);
                if (($sql[$i] ?? '') === ',') {
                    $i++;

                    continue;
                }
                break;
            }
            $i = $this->expect($sql, $i, ';', $stmt);
        }

        return ['meta' => $meta, 'rows' => $rows];
    }

    /** Skips whitespace and "-- " line comments. Block comments are not allowed. */
    private function skipSpace(string $s, int $i, int $n): int
    {
        while ($i < $n) {
            if (ctype_space($s[$i])) {
                $i++;
            } elseif ($s[$i] === '-' && ($s[$i + 1] ?? '') === '-') {
                $nl = strpos($s, "\n", $i);
                $i = $nl === false ? $n : $nl + 1;
            } else {
                break;
            }
        }

        return $i;
    }

    private function expect(string $s, int $i, string $char, int $stmt): int
    {
        if (($s[$i] ?? '') !== $char) {
            throw new MigrationError(__('migrate.err_statement', ['n' => $stmt]));
        }

        return $i + 1;
    }

    private function identifier(string $s, int $i, int $stmt): array
    {
        if (preg_match('/\G(?:`([a-z_][a-z0-9_]{0,63})`|"([a-z_][a-z0-9_]{0,63})"|([a-z_][a-z0-9_]{0,63}))/Ai', $s, $m, 0, $i)) {
            return [strtolower($m[1] ?: ($m[2] ?? '') ?: ($m[3] ?? '')), $i + strlen($m[0])];
        }
        throw new MigrationError(__('migrate.err_statement', ['n' => $stmt]));
    }

    /** A literal: NULL, TRUE/FALSE, a number or a quoted string. Nothing else (no functions, no subqueries). */
    private function value(string $s, int $i, int $stmt): array
    {
        if (preg_match('/\G(NULL|TRUE|FALSE)\b/Ai', $s, $m, 0, $i)) {
            $w = strtoupper($m[1]);

            return [$w === 'NULL' ? null : ($w === 'TRUE' ? 1 : 0), $i + strlen($m[0])];
        }
        if (preg_match('/\G-?\d+(\.\d+)?/A', $s, $m, 0, $i)) {
            return [$m[0], $i + strlen($m[0])];
        }
        if (($s[$i] ?? '') !== "'") {
            throw new MigrationError(__('migrate.err_statement', ['n' => $stmt]));
        }
        $i++;
        $buf = '';
        $n = strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if ($c === '\\' && $i + 1 < $n) {
                $e = $s[$i + 1];
                $buf .= match ($e) {
                    'n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0", 'Z' => "\x1A", default => $e
                };
                $i += 2;
            } elseif ($c === "'") {
                if (($s[$i + 1] ?? '') === "'") {
                    $buf .= "'";
                    $i += 2;
                } else {
                    return [$buf, $i + 1];
                }
            } else {
                $buf .= $c;
                $i++;
            }
        }
        throw new MigrationError(__('migrate.err_statement', ['n' => $stmt]));
    }

    // ------------------------------------------------------------------ import: plan / apply

    /**
     * Dry run ($apply = false) or real import. Returns per-table counts:
     * new, same (matched an existing record), replaced, skipped, missing_link, and conflict samples.
     * $conflict: 'skip' keeps the existing record, 'replace' overwrites it with the file's values.
     */
    public function run(array $parsed, string $conflict, bool $apply): array
    {
        $map = [];
        $report = [];
        $placeholder = -1;
        foreach (self::ORDER as $table) {
            $rows = $parsed['rows'][$table] ?? [];
            if (! $rows) {
                continue;
            }
            $r = ['rows' => count($rows), 'new' => 0, 'conflicts' => 0, 'replaced' => 0, 'skipped' => 0, 'missing_link' => 0, 'samples' => []];
            $cols = array_flip(self::columns($table, true));
            foreach ($rows as $row) {
                $oldId = $row['id'];
                unset($row['id']);
                $row = array_intersect_key($row, $cols);
                if (! $this->remap($table, $row, $map, $parsed)) {
                    $r['missing_link']++;

                    continue;
                }
                $existing = $this->match($table, $row);
                if ($existing !== null) {
                    $r['conflicts']++;
                    if (count($r['samples']) < 5) {
                        $r['samples'][] = $this->label($table, $row);
                    }
                    $map[$table][$oldId] = $existing;
                    if ($conflict === 'replace') {
                        $r['replaced']++;
                        if ($apply) {
                            unset($row['password']);
                            DB::table($table)->where('id', $existing)->update($row);
                        }
                    } else {
                        $r['skipped']++;
                    }

                    continue;
                }
                $r['new']++;
                if ($apply) {
                    $map[$table][$oldId] = DB::table($table)->insertGetId($this->fill($table, $row));
                } else {
                    $map[$table][$oldId] = $placeholder--;
                }
            }
            $report[$table] = $r;
        }

        return $report;
    }

    /** Rewrites foreign keys to this install's IDs. Returns false when a required link is missing. */
    private function remap(string $table, array &$row, array $map, array $parsed): bool
    {
        foreach (self::FKS[$table] as $col => $ref) {
            if (! array_key_exists($col, $row) || $row[$col] === null) {
                continue;
            }
            $old = $row[$col];
            if (isset($map[$ref][$old])) {
                $row[$col] = $map[$ref][$old];

                continue;
            }
            // The referenced table is in the file but that row was skipped, or is not part of this file at all.
            $inFile = ! empty($parsed['rows'][$ref]);
            $row[$col] = (! $inFile && DB::table($ref)->where('id', $old)->exists()) ? $old : null;
            if ($row[$col] === null && in_array($col, self::REQUIRED_FKS[$table] ?? [], true)) {
                return false;
            }
        }

        return true;
    }

    private function match(string $table, array $row): ?int
    {
        $q = DB::table($table);
        foreach (self::KEYS[$table] as $k) {
            if (! isset($row[$k]) || $row[$k] === '' || (is_int($row[$k]) && $row[$k] < 0)) {
                return null; // no usable key (or linked to a record that is new in this dry run)
            }
            $q->where($k, $row[$k]);
        }
        $id = $q->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Values a new row needs on this install that were deliberately left out of the file. */
    private function fill(string $table, array $row): array
    {
        if ($table === 'users' && empty($row['password'])) {
            $row['password'] = Hash::make(Str::random(40));
            $row['must_change_password'] = 1;
        }
        if ($table === 'students') {
            $row['qr_token'] = Str::random(32);
        }

        return $row;
    }

    private function label(string $table, array $row): string
    {
        return Str::limit(collect(self::KEYS[$table])->map(fn ($k) => (string) ($row[$k] ?? ''))->implode(' · '), 60);
    }

    /** Reads, decrypts (if needed) and parses an uploaded file. */
    public function load(string $content, ?string $passphrase): array
    {
        if (self::isEncrypted($content)) {
            if ($passphrase === null || $passphrase === '') {
                throw new MigrationError(__('migrate.err_need_passphrase'));
            }
            $content = self::decrypt($content, $passphrase);
        }

        return $this->parse($content);
    }

    public static function assertScopes(array $scopes): void
    {
        if (array_diff($scopes, array_keys(self::SCOPES))) {
            throw new RuntimeException('Unknown scope.');
        }
    }
}
