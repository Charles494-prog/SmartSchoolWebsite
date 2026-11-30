<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Substitution;
use App\Services\AcademicCalendar;
use App\Services\Attendance;
use App\Support\Role;
use App\Support\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Section 3: teachers take attendance per class session (checklist or QR), with a grace period.
 * Advisers get a read-only monitor of their advisory students across all subjects.
 */
class ClassAttendanceController extends Controller
{
    public const STATUSES = ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'];

    private function authorizeClass(ClassSubject $class): void
    {
        $u = auth()->user();
        // A substitute assigned to this class today may take its attendance (Phase 12).
        abort_unless($u->hasRole(Role::ADMIN, Role::REGISTRAR) || $class->teacher_id === $u->id || (School::allows('substitution') && Substitution::covers($u, $class)), 403);
    }

    public function show(ClassSubject $class)
    {
        $this->authorizeClass($class);
        $class->load('subject', 'section.gradeLevel');
        $session = AttendanceSession::openFor($class);
        $students = $class->section->enrollments()->with('student')->get()->pluck('student')->filter()->sortBy(['last_name', 'first_name'])->values();
        $records = AttendanceRecord::where('class_subject_id', $class->id)->whereDate('date', today())->get()->keyBy('student_id');
        $recent = AttendanceSession::where('class_subject_id', $class->id)->withCount(['records as absent_count' => fn ($q) => $q->where('status', 'absent'), 'records as late_count' => fn ($q) => $q->where('status', 'late')])
            ->latest('started_at')->limit(10)->get();

        return view('attendance.class', compact('class', 'session', 'students', 'records', 'recent') + ['grace' => Attendance::graceMinutes(), 'statuses' => self::STATUSES]);
    }

    public function start(Request $request, ClassSubject $class)
    {
        $this->authorizeClass($class);
        $d = $request->validate(['grace_minutes' => 'required|integer|min:0|max:60', 'mode' => 'required|in:manual,qr']);
        abort_if(AttendanceSession::openFor($class), 409, 'A session is already open for this class today.');
        if ($off = AcademicCalendar::noClassOn(today())) {
            return back()->withErrors(['mode' => 'No classes today ('.$off->title.'). Attendance sessions cannot be started.']);
        }
        $s = AttendanceSession::create(['class_subject_id' => $class->id, 'teacher_id' => auth()->id(), 'date' => today(), 'started_at' => now()] + $d);

        return $d['mode'] === 'qr'
            ? redirect()->route('attendance.scan', ['class' => $class->id])->with('ok', 'QR session started. Late after '.ampm($s->lateAfter()->format('H:i')).'.')
            : redirect()->route('class-attendance.show', $class)->with('ok', 'Session started. Late after '.ampm($s->lateAfter()->format('H:i')).'.');
    }

    public function save(Request $request, ClassSubject $class)
    {
        $this->authorizeClass($class);
        $session = AttendanceSession::openFor($class);
        abort_unless($session, 409, 'Start a session first.');
        $ids = $class->section->enrollments()->pluck('student_id')->all();
        $d = $request->validate(['status' => 'array', 'status.*' => 'nullable|in:present,late,absent,excused', 'blank_absent' => 'boolean', 'close' => 'boolean', 'taken_on' => 'nullable|date']);
        // A draft queued offline and sent on a later day must not land on the wrong date.
        abort_if(isset($d['taken_on']) && $d['taken_on'] !== today()->toDateString(), 422, 'This attendance was taken on another day and was not saved.');
        DB::transaction(function () use ($d, $ids, $class, $session) {
            foreach ($ids as $sid) {
                $st = $d['status'][$sid] ?? null;
                if (! $st && ! empty($d['blank_absent'])) {
                    $st = 'absent';
                }
                if (! $st) {
                    continue;
                }
                $rec = AttendanceRecord::updateOrCreate(
                    ['student_id' => $sid, 'date' => today()->toDateString(), 'class_subject_id' => $class->id],
                    ['section_id' => $class->section_id, 'attendance_session_id' => $session->id, 'status' => $st, 'recorded_by' => auth()->id()]
                );
                if ($rec->wasChanged('status') || $rec->wasRecentlyCreated) {
                    Attendance::notifyParents($rec);
                }
            }
            if (! empty($d['close'])) {
                $session->update(['closed_at' => now()]);
            }
        });

        return back()->with('ok', ! empty($d['close']) ? 'Attendance saved and the session is closed.' : 'Attendance saved.');
    }

    /** Read-only: the adviser's students, absences and lates per subject over the last 30 days. */
    public function advisory(Request $request)
    {
        $u = $request->user();
        $sections = Section::where('school_year_id', SchoolYear::current()?->id)
            ->when(! $u->hasRole(Role::ADMIN, Role::REGISTRAR, Role::PRINCIPAL), fn ($q) => $q->where('adviser_id', $u->id))
            ->with('gradeLevel')->orderBy('name')->get();
        $section = $sections->firstWhere('id', (int) $request->query('section')) ?? $sections->first();
        $days = (int) $request->query('days', 30);
        $rows = collect();
        $subjects = collect();
        if ($section) {
            $subjects = $section->classSubjects()->with('subject')->get()->sortBy('subject.name')->values();
            $stats = AttendanceRecord::where('section_id', $section->id)->whereNotNull('class_subject_id')->where('date', '>=', today()->subDays($days))
                ->whereIn('status', ['absent', 'late'])->selectRaw('student_id, class_subject_id, status, count(*) n')->groupBy('student_id', 'class_subject_id', 'status')->get()
                ->groupBy('student_id');
            $rows = $section->enrollments()->with('student')->get()->pluck('student')->filter()->sortBy(['last_name', 'first_name'])->map(function ($s) use ($stats) {
                $mine = $stats->get($s->id, collect());

                return ['student' => $s, 'cells' => $mine->groupBy('class_subject_id')->map(fn ($g) => ['absent' => (int) $g->where('status', 'absent')->sum('n'), 'late' => (int) $g->where('status', 'late')->sum('n')]),
                    'absent' => (int) $mine->where('status', 'absent')->sum('n'), 'late' => (int) $mine->where('status', 'late')->sum('n')];
            })->values();
        }

        return view('attendance.advisory', compact('sections', 'section', 'rows', 'subjects', 'days'));
    }
}
