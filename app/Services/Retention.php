<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Student;
use App\Support\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Superadmin retention rules for personal data (RA 10173): how long access-log rows are kept,
 * and what happens to graduates' records. Run nightly by eschool:prune; safe to run again.
 */
class Retention
{
    /** Activity-log actions that record someone looking at or exporting personal data. */
    public const ACCESS_ACTIONS = ['student_view', 'sensitive_list', 'sensitive_view', 'discipline_view', 'discipline_list', 'scholarship_view', 'export'];

    public const ACCESS_CHOICES = ['forever', '1', '3', '5', '10'];

    public const GRADUATE_CHOICES = ['full', 'minimal', 'delete'];

    public const YEAR_CHOICES = [1, 3, 5, 10];

    /** Student columns cleared in "minimal" mode (name, LRN, student number and date graduated stay). */
    private const PERSONAL_COLUMNS = ['birthplace', 'address', 'religion', 'phone', 'email', 'medical_notes', 'photo_path'];

    private const CHUNK = 200;

    public static function setting(string $key): string
    {
        return (string) (Setting::get($key) ?: Setting::DEFAULTS[$key]);
    }

    /** Deletes access-log rows older than the chosen number of years. Never deletes when "forever". */
    public function pruneAccessLogs(): int
    {
        $choice = self::setting('access_log_retention');
        if (! in_array($choice, self::ACCESS_CHOICES, true) || $choice === 'forever') {
            return 0;
        }
        $cutoff = now()->subYears((int) $choice);
        $total = 0;
        do {
            $ids = AuditLog::whereIn('action', self::ACCESS_ACTIONS)->where('created_at', '<', $cutoff)->limit(1000)->pluck('id');
            $total += $ids->isEmpty() ? 0 : AuditLog::whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);
        if ($total) {
            AuditLog::record('retention_access_logs', null, [], ['deleted' => $total, 'older_than_years' => (int) $choice], "Removed {$total} old access-log rows");
        }

        return $total;
    }

    /** @return array{minimized: int, deleted: int} */
    public function applyGraduates(): array
    {
        $mode = self::setting('graduate_retention');
        $result = ['minimized' => 0, 'deleted' => 0];
        if ($mode === 'minimal') {
            $result['minimized'] = $this->minimizeGraduates();
        } elseif ($mode === 'delete') {
            $years = (int) self::setting('graduate_retention_years');
            $result['deleted'] = $this->deleteGraduates(in_array($years, self::YEAR_CHOICES, true) ? $years : 5);
            $result['minimized'] = $this->minimizeGraduates(true);
        }

        return $result;
    }

    private function graduates()
    {
        return DB::table('students')->where('status', 'graduated');
    }

    /** @param bool $billedOnly delete mode: only graduates kept back from deletion because of billing records */
    private function minimizeGraduates(bool $billedOnly = false): int
    {
        $total = 0;
        $this->graduates()->whereNull('minimized_at')
            ->when($billedOnly, fn ($q) => $q->whereExists(fn ($q) => $q->select(DB::raw(1))->from('enrollments')
                ->join('student_accounts', 'student_accounts.enrollment_id', '=', 'enrollments.id')
                ->whereColumn('enrollments.student_id', 'students.id')))
            ->orderBy('id')->chunkById(self::CHUNK, function ($rows) use (&$total) {
                $ids = $rows->pluck('id')->all();
                DB::transaction(function () use ($rows, $ids) {
                    $this->purgeRelated($rows, $ids);
                    foreach ($rows as $row) {
                        DB::table('students')->where('id', $row->id)->update(
                            array_fill_keys(self::PERSONAL_COLUMNS, null)
                            + ['graduated_at' => $row->graduated_at ?? substr((string) $row->updated_at, 0, 10), 'minimized_at' => now(), 'updated_at' => now()]
                        );
                    }
                });
                $total += count($ids);
            });
        if ($total) {
            AuditLog::record('retention_graduates_minimized', null, [], ['students' => $total], "Kept only name, LRN and date graduated for {$total} graduates");
        }

        return $total;
    }

    private function deleteGraduates(int $years): int
    {
        $cutoff = now()->subYears($years)->toDateString();
        $total = 0;
        // Graduates with any billing record are never deleted: payments, OR numbers and balances are financial
        // records the school must keep. They are reduced to the minimal record instead (see minimizeGraduates).
        $this->graduates()->where(fn ($q) => $q->where('graduated_at', '<', $cutoff)->orWhere(fn ($q) => $q->whereNull('graduated_at')->where('updated_at', '<', $cutoff)))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('enrollments')
                ->join('student_accounts', 'student_accounts.enrollment_id', '=', 'enrollments.id')
                ->whereColumn('enrollments.student_id', 'students.id'))
            ->orderBy('id')->chunkById(self::CHUNK, function ($rows) use (&$total) {
                $ids = $rows->pluck('id')->all();
                DB::transaction(function () use ($rows, $ids) {
                    $this->purgeRelated($rows, $ids);
                    $userIds = $rows->pluck('user_id')->filter()->all();
                    DB::table('students')->whereIn('id', $ids)->delete();
                    DB::table('users')->whereIn('id', $userIds)->where('role', Role::STUDENT)->delete();
                });
                $total += count($ids);
            });
        if ($total) {
            AuditLog::record('retention_graduates_deleted', null, [], ['students' => $total, 'older_than_years' => $years], "Deleted {$total} graduate records older than {$years} years");
        }

        return $total;
    }

    /**
     * Guardians and their parent logins (when no other student uses them), the admission application and its
     * uploaded documents, health, guidance, discipline, attendance, measurements, non-LRN identifiers and photos.
     */
    private function purgeRelated($rows, array $ids): void
    {
        $guardianIds = DB::table('guardian_student')->whereIn('student_id', $ids)->pluck('guardian_id')->unique()->all();
        DB::table('guardian_student')->whereIn('student_id', $ids)->delete();
        if ($guardianIds) {
            $stillUsed = DB::table('guardian_student')->whereIn('guardian_id', $guardianIds)->pluck('guardian_id')->all();
            $unused = array_values(array_diff($guardianIds, $stillUsed));
            $parentUsers = DB::table('guardians')->whereIn('id', $unused)->whereNotNull('user_id')->pluck('user_id')->unique()->all();
            DB::table('guardians')->whereIn('id', $unused)->delete();
            if ($parentUsers) {
                $linked = DB::table('guardians')->whereIn('user_id', $parentUsers)->pluck('user_id')->all();
                DB::table('users')->whereIn('id', array_diff($parentUsers, $linked))->where('role', Role::PARENT)->delete();
            }
        }
        $appIds = DB::table('applications')->whereIn('student_id', $ids)->pluck('id')->all();
        if ($appIds) {
            foreach (DB::table('application_documents')->whereIn('application_id', $appIds)->pluck('path') as $path) {
                Storage::disk('local')->delete($path);
            }
            DB::table('application_documents')->whereIn('application_id', $appIds)->delete();
            DB::table('applications')->whereIn('id', $appIds)->delete();
        }
        foreach (['clinic_visits', 'guidance_records', 'attendance_records', 'discipline_incidents', 'learner_measurements'] as $table) {
            DB::table($table)->whereIn('student_id', $ids)->delete();
        }
        $lrnType = DB::table('identifier_types')->where('key', 'lrn')->value('id');
        DB::table('person_identifiers')->where('person_type', Student::class)->whereIn('person_id', $ids)
            ->when($lrnType, fn ($q) => $q->where('identifier_type_id', '!=', $lrnType))->delete();
        foreach ($rows as $row) {
            if ($row->photo_path) {
                Storage::disk('local')->delete($row->photo_path);
            }
        }
    }
}
