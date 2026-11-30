<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\SchoolYear;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Early warning: students with rising absences, falling grades or missing work in the recent window,
 * compared with the window before it. Thresholds live in Settings (ew_*).
 */
class EarlyWarning
{
    public function thresholds(): array
    {
        return [
            'window' => max(1, (int) Setting::get('ew_window_days')),
            'absences' => max(1, (int) Setting::get('ew_absences')),
            'grade_drop' => max(1, (int) Setting::get('ew_grade_drop')),
            'missing' => max(1, (int) Setting::get('ew_missing_work')),
        ];
    }

    /**
     * Flagged students. Pass an adviser to limit to their advisory sections.
     *
     * @return Collection<int, array{enrollment: Enrollment, reasons: list<string>}>
     */
    public function flags(?User $adviser = null): Collection
    {
        $sy = SchoolYear::current();
        if (! $sy) {
            return collect();
        }
        $t = $this->thresholds();
        $enrollments = Enrollment::with(['student', 'section.gradeLevel'])
            ->where('school_year_id', $sy->id)->where('status', 'enrolled')->whereNotNull('section_id')
            ->when($adviser, fn ($q) => $q->whereHas('section', fn ($s) => $s->where('adviser_id', $adviser->id)))
            ->get();
        if ($enrollments->isEmpty()) {
            return collect();
        }
        $ids = $enrollments->pluck('student_id')->all();
        $now = now();
        $curFrom = $now->copy()->subDays($t['window'])->startOfDay();
        $prevFrom = $curFrom->copy()->subDays($t['window']);

        $absences = fn ($from, $to) => AttendanceRecord::whereIn('student_id', $ids)->where('status', 'absent')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('student_id')->selectRaw('student_id, COUNT(DISTINCT date) as n')->pluck('n', 'student_id');
        $absNow = $absences($curFrom, $now);
        $absBefore = $absences($prevFrom, $curFrom->copy()->subDay());

        $grades = fn ($from, $to) => DB::table('scores')->join('assessments', 'assessments.id', '=', 'scores.assessment_id')
            ->whereNull('assessments.deleted_at')->whereIn('scores.student_id', $ids)->whereNotNull('scores.score')->where('assessments.max_score', '>', 0)
            ->whereBetween(DB::raw('COALESCE(assessments.given_on, DATE(scores.created_at))'), [$from->toDateString(), $to->toDateString()])
            ->groupBy('scores.student_id')->selectRaw('scores.student_id as sid, AVG(scores.score * 100.0 / assessments.max_score) as avg')->pluck('avg', 'sid');
        $gradeNow = $grades($curFrom, $now);
        $gradeBefore = $grades($prevFrom, $curFrom->copy()->subDay());

        $sectionIds = $enrollments->pluck('section_id')->unique()->all();
        $due = Assignment::join('class_subjects', 'class_subjects.id', '=', 'assignments.class_subject_id')
            ->whereIn('class_subjects.section_id', $sectionIds)->whereBetween('assignments.due_at', [$curFrom, $now])
            ->get(['assignments.id', 'class_subjects.section_id'])->groupBy('section_id')->map(fn ($g) => $g->pluck('id')->all());
        $submitted = Submission::whereIn('assignment_id', $due->flatten()->all())->whereIn('student_id', $ids)
            ->get(['student_id', 'assignment_id'])->groupBy('student_id')->map(fn ($g) => $g->pluck('assignment_id')->all());

        return $enrollments->map(function (Enrollment $e) use ($t, $absNow, $absBefore, $gradeNow, $gradeBefore, $due, $submitted) {
            $sid = $e->student_id;
            $reasons = [];
            $a = (int) ($absNow[$sid] ?? 0);
            if ($a >= $t['absences'] && $a > (int) ($absBefore[$sid] ?? 0)) {
                $reasons[] = "{$a} absences in the last {$t['window']} days (up from ".(int) ($absBefore[$sid] ?? 0).')';
            }
            if (isset($gradeNow[$sid], $gradeBefore[$sid]) && ($drop = (float) $gradeBefore[$sid] - (float) $gradeNow[$sid]) >= $t['grade_drop']) {
                $reasons[] = 'Scores fell by '.round($drop).' points (from '.round((float) $gradeBefore[$sid]).'% to '.round((float) $gradeNow[$sid]).'%)';
            }
            $missing = count(array_diff($due[$e->section_id] ?? [], $submitted[$sid] ?? []));
            if ($missing >= $t['missing']) {
                $reasons[] = "{$missing} missing ".($missing === 1 ? 'piece' : 'pieces').' of work';
            }

            return ['enrollment' => $e, 'reasons' => $reasons];
        })->filter(fn ($r) => $r['reasons'] !== [])->sortBy(fn ($r) => $r['enrollment']->student?->last_name)->values();
    }
}
