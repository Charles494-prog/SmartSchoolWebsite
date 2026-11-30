<?php

namespace App\Services;

use App\Models\ClassSubject;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\ImportBatch;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Support\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

/**
 * Bulk import: upload → column mapping → validation preview → dry-run → commit, and rollback of a batch.
 * Every created record goes through Eloquent, so the Auditable trait logs it; the batch keeps the ids so
 * the whole batch can be undone later.
 */
class Importer
{
    public const MAX_ROWS = 2000;

    /** @return array<string, array{label: string, roles: list<string>, model: class-string<Model>, fields: array<string, array{0: string, 1: string}>}> */
    public static function types(): array
    {
        return [
            'students' => [
                'label' => 'Students', 'roles' => [Role::ADMIN, Role::REGISTRAR], 'model' => Student::class,
                'fields' => [
                    'lrn' => ['LRN', 'nullable|digits:12|unique:students,lrn'],
                    'first_name' => ['First name', 'required|max:80'],
                    'middle_name' => ['Middle name', 'nullable|max:80'],
                    'last_name' => ['Last name', 'required|max:80'],
                    'suffix' => ['Suffix', 'nullable|max:10'],
                    'sex' => ['Sex', 'required|in:Male,Female'],
                    'birthdate' => ['Birthdate', 'required|date|before:today'],
                    'address' => ['Address', 'nullable|max:255'],
                    'phone' => ['Phone', 'nullable|max:30'],
                    'email' => ['Email', 'nullable|email|max:255'],
                ],
            ],
            'staff' => [
                'label' => 'Staff', 'roles' => [Role::ADMIN, Role::HR], 'model' => Employee::class,
                'fields' => [
                    'employee_no' => ['Employee number', 'nullable|max:30|unique:employees,employee_no'],
                    'first_name' => ['First name', 'required|max:80'],
                    'middle_name' => ['Middle name', 'nullable|max:80'],
                    'last_name' => ['Last name', 'required|max:80'],
                    'position' => ['Position', 'required|max:120'],
                    'department' => ['Department', 'nullable|max:120'],
                    'employment_type' => ['Employment type', 'nullable|in:'.implode(',', array_keys(Employee::TYPES))],
                    'date_hired' => ['Date hired', 'nullable|date'],
                    'monthly_salary' => ['Monthly salary', 'nullable|numeric|min:0|max:9999999'],
                ],
            ],
            'sections' => [
                'label' => 'Sections', 'roles' => [Role::ADMIN, Role::REGISTRAR], 'model' => Section::class,
                'fields' => [
                    'name' => ['Section name', 'required|max:60'],
                    'grade_level_id' => ['Grade level', 'required|integer'],
                    'school_year_id' => ['School year', 'required|integer'],
                    'room' => ['Room', 'nullable|max:40'],
                    'capacity' => ['Capacity', 'nullable|integer|min:1|max:200'],
                ],
            ],
            'subjects' => [
                'label' => 'Subjects', 'roles' => [Role::ADMIN, Role::REGISTRAR], 'model' => Subject::class,
                'fields' => [
                    'code' => ['Code', 'required|max:30'],
                    'name' => ['Subject name', 'required|max:255'],
                    'grade_level_id' => ['Grade level', 'nullable|integer'],
                    'semester' => ['Semester', 'nullable|in:1,2'],
                    'hours_per_week' => ['Hours per week', 'nullable|integer|min:0|max:40'],
                ],
            ],
        ];
    }

    /** Types this user may import. */
    public static function allowedTypes(?User $u): array
    {
        return array_filter(self::types(), fn ($t) => $u && in_array($u->role, $t['roles'], true));
    }

    /** Read a CSV or XLSX upload into headers + rows (strings). */
    public static function read(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['csv', 'txt'], true)) {
            $rows = [];
            $h = fopen($file->getRealPath(), 'r');
            while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
                $rows[] = $r;
            }
            fclose($h);
            if (isset($rows[0][0])) {
                $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rows[0][0]);
            }
        } else {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $rows = $reader->load($file->getRealPath())->getActiveSheet()->toArray(null, true, true, false);
        }
        $rows = array_values(array_filter(array_map(
            fn ($r) => array_map(fn ($v) => trim((string) ($v ?? '')), (array) $r),
            $rows
        ), fn ($r) => implode('', $r) !== ''));
        if (count($rows) < 2) {
            throw new RuntimeException('The file needs a header row and at least one data row.');
        }
        if (count($rows) - 1 > self::MAX_ROWS) {
            throw new RuntimeException('Up to '.self::MAX_ROWS.' rows per file. Split the file and import each part.');
        }
        $headers = array_shift($rows);

        return ['headers' => $headers, 'rows' => $rows];
    }

    /** Best guess of header index per field, from header names. */
    public static function guessMapping(string $type, array $headers): array
    {
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
        $aliases = ['grade_level_id' => ['grade', 'gradelevel', 'level', 'year level'], 'school_year_id' => ['schoolyear', 'sy'], 'birthdate' => ['birthday', 'dateofbirth', 'dob'], 'sex' => ['gender'], 'employee_no' => ['employeeno', 'empno', 'employeeid'], 'lrn' => ['learnerreferencenumber']];
        $out = [];
        foreach (self::types()[$type]['fields'] as $key => [$label]) {
            $cands = array_map($norm, [$key, $label, ...($aliases[$key] ?? [])]);
            foreach ($headers as $i => $h) {
                if (in_array($norm($h), $cands, true)) {
                    $out[$key] = $i;
                    break;
                }
            }
        }

        return $out;
    }

    /** Turn one raw row into attributes using the mapping (lookups and normalising included). */
    public static function attributes(string $type, array $row, array $mapping): array
    {
        $a = [];
        foreach (self::types()[$type]['fields'] as $key => $_) {
            $i = $mapping[$key] ?? null;
            $v = ($i !== null && $i !== '') ? trim((string) ($row[(int) $i] ?? '')) : '';
            $a[$key] = $v === '' ? null : $v;
        }
        if (array_key_exists('sex', $a) && $a['sex'] !== null) {
            $a['sex'] = ['m' => 'Male', 'male' => 'Male', 'f' => 'Female', 'female' => 'Female'][strtolower($a['sex'])] ?? $a['sex'];
        }
        foreach (['birthdate', 'date_hired'] as $d) {
            if (! empty($a[$d])) {
                $a[$d] = self::date($a[$d]);
            }
        }
        if (array_key_exists('grade_level_id', $a) && $a['grade_level_id'] !== null) {
            $a['grade_level_id'] = self::lookup('grade', $a['grade_level_id']);
        }
        if ($type === 'sections') {
            $a['school_year_id'] = $a['school_year_id'] !== null ? self::lookup('sy', $a['school_year_id']) : SchoolYear::current()?->id;
            $a['capacity'] ??= 40;
        }
        if ($type === 'staff') {
            $a['employment_type'] = $a['employment_type'] ? Str::snake(strtolower(str_replace('-', ' ', $a['employment_type']))) : 'regular';
            $a['monthly_salary'] = $a['monthly_salary'] !== null ? str_replace(',', '', $a['monthly_salary']) : 0;
        }
        if (array_key_exists('lrn', $a) && $a['lrn'] !== null) {
            $a['lrn'] = preg_replace('/\D/', '', $a['lrn']);
        }

        return $a;
    }

    /**
     * Validate every row and dry-run the inserts inside a transaction that is always rolled back.
     *
     * @return array{rows: list<array{line: int, values: array, errors: list<string>}>, errors: int}
     */
    public static function preview(ImportBatch $batch): array
    {
        $type = $batch->type;
        $fields = self::types()[$type]['fields'];
        $model = self::types()[$type]['model'];
        $out = [];
        $seen = [];
        $errors = 0;

        DB::beginTransaction();
        try {
            foreach ($batch->payload['rows'] as $n => $row) {
                $a = self::attributes($type, $row, $batch->mapping ?? []);
                $errs = [];
                $rules = array_map(fn ($f) => $f[1], $fields);
                foreach (['grade_level_id' => 'Grade level not found. Use a name from Grade levels, e.g. "Grade 7".', 'school_year_id' => 'School year not found, e.g. "2026-2027".'] as $k => $msg) {
                    if (array_key_exists($k, $a) && $a[$k] === false) {
                        $errs[] = $msg;
                        $a[$k] = null;
                        unset($rules[$k]);
                    }
                }
                $v = Validator::make($a, $rules, [], array_map(fn ($f) => $f[0], $fields));
                $errs = [...$v->errors()->all(), ...$errs];
                if ($type === 'staff' && ! $errs && $a['employee_no'] === null) {
                    $a['employee_no'] = Employee::nextNumber();
                }
                $key = self::dupKey($type, $a);
                if ($key !== null) {
                    if (isset($seen[$key])) {
                        $errs[] = 'Same as row '.$seen[$key].' in this file.';
                    }
                    $seen[$key] ??= $n + 2;
                }
                if (! $errs && ($dup = self::existing($type, $a))) {
                    $errs[] = $dup;
                }
                if (! $errs) {
                    try {
                        DB::transaction(fn () => $model::create($a));   // savepoint: one bad row doesn't spoil the rest
                    } catch (Throwable $e) {
                        $errs[] = 'Could not be saved: the database refused this row.';
                        Log::info('import.dry_run_row_failed', ['batch' => $batch->id, 'line' => $n + 2, 'error' => class_basename($e)]);
                    }
                }
                $errors += $errs ? 1 : 0;
                $out[] = ['line' => $n + 2, 'values' => $a, 'errors' => $errs];
            }
        } finally {
            DB::rollBack();
        }

        return ['rows' => $out, 'errors' => $errors];
    }

    /** Create the valid rows; invalid ones are skipped. Returns the number created. */
    public static function commit(ImportBatch $batch): int
    {
        $preview = self::preview($batch);
        $model = self::types()[$batch->type]['model'];

        return DB::transaction(function () use ($batch, $preview, $model) {
            $ids = [];
            foreach ($preview['rows'] as $r) {
                if (! $r['errors']) {
                    $ids[] = $model::create($r['values'])->id;
                }
            }
            // The rows are no longer needed once saved: drop them (keep the minimum personal data).
            $batch->update(['status' => 'committed', 'created_ids' => $ids, 'committed_at' => now(), 'error_count' => $preview['errors'], 'payload' => null]);

            return count($ids);
        });
    }

    /**
     * Delete what the batch created. Records already in use (enrolled students, sections with classes, …)
     * are kept and counted.
     *
     * @return array{deleted: int, kept: int}
     */
    public static function rollback(ImportBatch $batch): array
    {
        $model = self::types()[$batch->type]['model'];
        $deleted = $kept = 0;
        DB::transaction(function () use ($batch, $model, &$deleted, &$kept) {
            foreach ($model::whereIn('id', $batch->created_ids ?? [])->get() as $m) {
                if (self::inUse($batch->type, $m)) {
                    $kept++;

                    continue;
                }
                $m->delete();
                $deleted++;
            }
            $batch->update(['status' => 'rolled_back', 'rolled_back_at' => now()]);
        });

        return ['deleted' => $deleted, 'kept' => $kept];
    }

    /** A CSV template with the expected headers. */
    public static function template(string $type): string
    {
        return implode(',', array_map(fn ($f) => '"'.$f[0].'"', self::types()[$type]['fields']))."\n";
    }

    private static function inUse(string $type, Model $m): bool
    {
        return match ($type) {
            'students' => Enrollment::where('student_id', $m->id)->exists() || $m->user_id !== null,
            'staff' => $m->user_id !== null,
            'sections' => Enrollment::where('section_id', $m->id)->exists() || ClassSubject::where('section_id', $m->id)->exists(),
            'subjects' => ClassSubject::where('subject_id', $m->id)->exists(),
            default => false,
        };
    }

    private static function dupKey(string $type, array $a): ?string
    {
        return match ($type) {
            'students' => $a['lrn'] ? 'lrn:'.$a['lrn'] : strtolower($a['last_name'].'|'.$a['first_name'].'|'.$a['birthdate']),
            'staff' => $a['employee_no'] ? 'no:'.$a['employee_no'] : null,
            'sections' => strtolower($a['name'].'|'.$a['grade_level_id'].'|'.$a['school_year_id']),
            'subjects' => strtolower($a['code'].'|'.$a['grade_level_id']),
            default => null,
        };
    }

    private static function existing(string $type, array $a): ?string
    {
        return match ($type) {
            'students' => Student::where('last_name', $a['last_name'])->where('first_name', $a['first_name'])->whereDate('birthdate', $a['birthdate'])->exists() ? 'A student with this name and birthdate already exists.' : null,
            'sections' => Section::where('name', $a['name'])->where('grade_level_id', $a['grade_level_id'])->where('school_year_id', $a['school_year_id'])->exists() ? 'This section already exists for that grade and school year.' : null,
            'subjects' => Subject::where('code', $a['code'])->where('grade_level_id', $a['grade_level_id'])->exists() ? 'A subject with this code already exists for that grade.' : null,
            default => null,
        };
    }

    /** Grade level / school year by name; false when not found. */
    private static function lookup(string $what, string $value): int|false
    {
        $v = strtolower(trim($value));
        $id = $what === 'grade'
            ? GradeLevel::whereRaw('lower(name) = ?', [$v])->value('id') ?? (ctype_digit($v) ? GradeLevel::whereRaw('lower(name) = ?', ['grade '.$v])->value('id') : null)
            : SchoolYear::whereRaw('lower(name) = ?', [$v])->value('id');

        return $id ?? false;
    }

    private static function date(string $v): ?string
    {
        if (is_numeric($v) && (float) $v > 20000 && (float) $v < 80000) {   // Excel serial date
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        try {
            return Carbon::parse($v)->toDateString();
        } catch (Throwable) {
            return $v;   // left as typed so validation reports it
        }
    }
}
