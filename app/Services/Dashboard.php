<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Assessment;
use App\Models\AttendanceRecord;
use App\Models\ClassSubject;
use App\Models\Enrollment;
use App\Models\FeeItem;
use App\Models\GradeLevel;
use App\Models\Payment;
use App\Models\Room;
use App\Models\ScheduleSlot;
use App\Models\SchoolYear;
use App\Models\Score;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentAccount;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\User;
use App\Support\GradeScale;
use App\Support\Role;
use App\Support\School;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers behind the staff home page. Every metric is one grouped/aggregate query so the
 * page cost stays flat however many grade levels, school years or accounts there are.
 * Nothing is cached: these are cheap enough and must be current.
 */
class Dashboard
{
    /** Getting-started checklist for administrators. */
    public static function setupSteps(?SchoolYear $sy): array
    {
        $enrolled = Enrollment::where('school_year_id', $sy?->id);

        return [
            ['School information & logo', Setting::get('school_name') !== 'My School', route('settings.edit')],
            ['Current school year', (bool) $sy, route('crud.index', 'school-years')],
            ['Grade levels', GradeLevel::exists(), route('crud.index', 'grade-levels')],
            ['Rooms and their seats', Room::exists(), route('crud.index', 'rooms')],
            ['Subjects with grading weights', Subject::exists(), route('crud.index', 'subjects')],
            ['Staff accounts (registrar, teachers, cashier…)', User::where('role', Role::TEACHER)->exists(), route('crud.index', 'users')],
            ['Sections, advisers & teachers per subject', Section::where('school_year_id', $sy?->id)->exists(), route('sections.index')],
            ['Fees for the school year', FeeItem::where('school_year_id', $sy?->id)->exists(), route('crud.index', 'fee-items')],
            [School::allows('online_application') ? 'Enroll students (or share the online application link)' : 'Enroll students', (clone $enrolled)->exists(), route('applications.index')],
            ['Print QR ID cards for students', (clone $enrolled)->whereNotNull('section_id')->exists() && Setting::get('qr_printed') === '1', route('qr.cards')],
        ];
    }

    /** Admin / registrar / cashier overview. */
    public static function office(?SchoolYear $sy): array
    {
        $billed = (float) StudentAccount::whereHas('enrollment', fn ($e) => $e->where('school_year_id', $sy?->id))->sum('net_amount');
        $collected = (float) Payment::where('is_void', false)
            ->whereHas('account.enrollment', fn ($e) => $e->where('school_year_id', $sy?->id))->sum('amount');
        $byLevel = self::enrolledByLevel($sy);

        return [
            'enrolledCount' => (int) $byLevel->sum(1),
            'byLevel' => $byLevel,
            'trend' => self::trend(),
            'pendingApps' => Application::whereIn('status', ['pending', 'for_review'])->count(),
            'billed' => $billed,
            'collected' => $collected,
            'rate' => $billed > 0 ? round($collected / $billed * 100, 1) : 0,
            'today' => self::todayAttendance(),
            'failing' => array_slice(self::failing($sy), 0, 15),
        ];
    }

    /** Principal / dean / department head: academic overview. */
    public static function academic(User $u, ?SchoolYear $sy): array
    {
        $failing = self::failing($sy);

        return [
            'approvalsPending' => Approvals::pendingFor($u)->count(),
            'attendanceByLevel' => self::attendanceRateByLevel($sy),
            'failingByLevel' => collect($failing)->groupBy('level')->map(fn ($rows, $level) => [$level, $rows->pluck('student.id')->unique()->count()])->values(),
            'failingCount' => collect($failing)->pluck('student.id')->unique()->count(),
            'failing' => array_slice($failing, 0, 15),
            'today' => self::todayAttendance(),
        ];
    }

    /** Teacher: today's classes, all classes, advisory sections and classwork waiting to be checked. */
    public static function teacher(User $u, ?SchoolYear $sy): array
    {
        $classes = ClassSubject::with('subject', 'section.gradeLevel')->where('teacher_id', $u->id)
            ->whereHas('section', fn ($s) => $s->where('school_year_id', $sy?->id))->get();
        $toCheck = ! School::allows('classwork') ? collect() : Submission::query()->whereNull('submissions.score')
            ->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')->whereNull('assignments.deleted_at')
            ->whereIn('assignments.class_subject_id', $classes->pluck('id'))
            ->groupBy('assignments.class_subject_id')->selectRaw('assignments.class_subject_id, count(*) c')->pluck('c', 'class_subject_id');

        return [
            'classes' => $classes,
            'todaySlots' => ScheduleSlot::with('classSubject.subject', 'classSubject.section.gradeLevel')->where('day_of_week', now()->dayOfWeekIso)
                ->whereIn('class_subject_id', $classes->pluck('id'))->orderBy('starts_at')->get(),
            'advisory' => Section::with('gradeLevel')->where('adviser_id', $u->id)->where('school_year_id', $sy?->id)
                ->withCount(['enrollments' => fn ($q) => $q->where('status', 'enrolled')])->get(),
            'toCheck' => $classes->filter(fn ($c) => ($toCheck[$c->id] ?? 0) > 0)->map(fn ($c) => ['class' => $c, 'count' => (int) $toCheck[$c->id]])->values(),
            'formsDue' => School::module('official_forms') ? OfficialForms::dueFor($u, $sy?->id) : collect(),
        ];
    }

    /** [[grade level name, enrolled count]] in grade order, one grouped query. */
    public static function enrolledByLevel(?SchoolYear $sy): Collection
    {
        return Enrollment::query()->join('grade_levels', 'grade_levels.id', '=', 'enrollments.grade_level_id')
            ->where('enrollments.school_year_id', $sy?->id)->where('enrollments.status', 'enrolled')
            ->groupBy('grade_levels.id', 'grade_levels.name', 'grade_levels.sort_order')->orderBy('grade_levels.sort_order')
            ->selectRaw('grade_levels.name, count(*) c')->get()->map(fn ($r) => [$r->name, (int) $r->c]);
    }

    /** [[school year name, enrollments]] oldest first, one grouped query. */
    public static function trend(): Collection
    {
        return SchoolYear::query()->leftJoin('enrollments', 'enrollments.school_year_id', '=', 'school_years.id')
            ->groupBy('school_years.id', 'school_years.name', 'school_years.starts_on')->orderBy('school_years.starts_on')
            ->selectRaw('school_years.name, count(enrollments.id) c')->get()->map(fn ($r) => [$r->name, (int) $r->c]);
    }

    /** Today's daily (gate/adviser) attendance: status => count. */
    public static function todayAttendance(): Collection
    {
        // One status per student currently enrolled this school year (Asia/Manila "today").
        // The daily (gate/adviser) record wins; schools that only take class attendance still count:
        // a student marked in any class today counts once, with their best class status.
        // (Before: only daily records were counted, so class-only schools always showed 0, and records
        // of students from other school years or no longer enrolled were included.)
        $sy = SchoolYear::current();
        $rank = ['present' => 0, 'late' => 1, 'excused' => 2, 'absent' => 3];
        $best = [];
        AttendanceRecord::query()->whereDate('attendance_records.date', today())
            ->whereIn('attendance_records.student_id', Enrollment::where('school_year_id', $sy?->id)->where('status', 'enrolled')->select('student_id'))
            ->get(['attendance_records.student_id', 'attendance_records.class_subject_id', 'attendance_records.status'])
            ->each(function ($r) use (&$best, $rank) {
                $daily = $r->class_subject_id === null;
                $cur = $best[$r->student_id] ?? null;
                if (! isset($rank[$r->status]) || ($cur && $cur['daily'] && ! $daily)) {
                    return;
                }
                if (! $cur || ($daily && ! $cur['daily']) || $rank[$r->status] < $rank[$cur['status']]) {
                    $best[$r->student_id] = ['status' => $r->status, 'daily' => $daily];
                }
            });

        return collect($best)->countBy('status');
    }

    /** Daily attendance rate (present + late over all marked) this month per grade level. */
    public static function attendanceRateByLevel(?SchoolYear $sy): Collection
    {
        return AttendanceRecord::query()->join('sections', 'sections.id', '=', 'attendance_records.section_id')
            ->join('grade_levels', 'grade_levels.id', '=', 'sections.grade_level_id')
            ->where('sections.school_year_id', $sy?->id)->whereNull('attendance_records.class_subject_id')
            ->whereBetween('attendance_records.date', [now()->startOfMonth()->toDateString(), now()->toDateString()])
            ->groupBy('grade_levels.id', 'grade_levels.name', 'grade_levels.sort_order')->orderBy('grade_levels.sort_order')
            ->selectRaw("grade_levels.name, sum(case when attendance_records.status in ('present','late') then 1 else 0 end) ok, count(*) c")
            ->get()->map(fn ($r) => [$r->name, $r->c ? round($r->ok / $r->c * 100, 1) : 0]);
    }

    /**
     * Students below passing in the latest grading period of each class this school year, lowest first.
     * Only the latest period with assessments is checked: that is the one that can still be acted on.
     */
    public static function failing(?SchoolYear $sy): array
    {
        if (! $sy) {
            return [];
        }
        $latest = Assessment::query()->join('class_subjects', 'class_subjects.id', '=', 'assessments.class_subject_id')
            ->join('sections', 'sections.id', '=', 'class_subjects.section_id')->where('sections.school_year_id', $sy->id)
            ->groupBy('assessments.class_subject_id')->selectRaw('assessments.class_subject_id, max(assessments.term) t')->pluck('t', 'class_subject_id');
        if ($latest->isEmpty()) {
            return [];
        }
        $out = [];
        // Load every class's latest-period assessments, their scores and the rosters in a few queries, not three per class.
        $classes = ClassSubject::with(['subject', 'section.gradeLevel', 'assessments' => fn ($q) => $q->where(function ($q) use ($latest) {
            foreach ($latest as $csId => $t) {
                $q->orWhere(fn ($q) => $q->where('class_subject_id', $csId)->where('term', $t));
            }
        })])->whereIn('id', $latest->keys())->get();
        $scores = Score::whereIn('assessment_id', $classes->flatMap->assessments->pluck('id'))->get()->groupBy('assessment_id');
        $roster = Student::query()->join('enrollments', 'enrollments.student_id', '=', 'students.id')
            ->whereIn('enrollments.section_id', $classes->pluck('section_id')->unique())->where('enrollments.status', 'enrolled')
            ->orderByRaw("CASE WHEN students.sex = 'Male' THEN 0 ELSE 1 END")->orderBy('students.last_name')->orderBy('students.first_name')
            ->select('students.*', 'enrollments.section_id as roster_section_id')->get()->groupBy('roster_section_id');
        foreach ($classes as $cs) {
            $t = (int) $latest[$cs->id];
            $passing = GradeScale::passing($cs->section->grade_level_id); // level's own passing score, else the default
            $mine = $cs->assessments->flatMap(fn ($a) => $scores[$a->id] ?? [])->groupBy('student_id');
            foreach (Grading::sheet($cs, $t, $roster[$cs->section_id] ?? collect(), $mine) as $row) {
                if ($row['quarterly'] !== null && $row['quarterly'] < $passing) {
                    $out[] = ['student' => $row['student'], 'subject' => $cs->subject->name, 'section' => $cs->section->label(),
                        'level' => $cs->section->gradeLevel?->name ?? '', 'term' => $t, 'grade' => $row['quarterly']];
                }
            }
        }
        usort($out, fn ($a, $b) => $a['grade'] <=> $b['grade']);

        return $out;
    }

    /** Roles that get the academic overview. */
    public static function isAcademicLead(User $u): bool
    {
        return $u->hasRole(Role::PRINCIPAL, Role::DEAN, Role::HEAD) || DB::table('departments')->where('head_id', $u->id)->exists();
    }
}
