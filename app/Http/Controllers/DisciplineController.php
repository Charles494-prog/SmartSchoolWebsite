<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DisciplineIncident;
use App\Models\Enrollment;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Support\Role;
use App\Support\School;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Phase 12: discipline incidents and sanctions. Guidance and admin see every record; an adviser sees
 * only students of the sections they advise this year. Every view is logged (RA 10173).
 * Parents see only resolved incidents of their own children, as a short summary.
 */
class DisciplineController extends Controller
{
    /** Student ids this user may see, or null for all. */
    private function scope(User $u): ?array
    {
        if ($u->hasRole(Role::ADMIN, Role::GUIDANCE)) {
            return null;
        }
        $sections = Section::where('school_year_id', SchoolYear::current()?->id)->where('adviser_id', $u->id)->pluck('id');
        abort_if($sections->isEmpty(), 403, 'Only advisers, guidance and the administrator can see discipline records.');

        return Enrollment::whereIn('section_id', $sections)->pluck('student_id')->all();
    }

    private function authorizeStudent(User $u, int $studentId): void
    {
        $ids = $this->scope($u);
        abort_unless($ids === null || in_array($studentId, $ids), 403);
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $ids = $this->scope($u);
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');
        $incidents = DisciplineIncident::with('student')
            ->when($ids !== null, fn ($w) => $w->whereIn('student_id', $ids))
            ->when(in_array($status, ['open', 'resolved'], true), fn ($w) => $w->where('status', $status))
            ->when($q !== '', fn ($w) => $w->whereHas('student', fn ($s) => $s->where('last_name', 'like', $q.'%')->orWhere('first_name', 'like', $q.'%')->orWhere('student_no', $q)))
            ->latest('occurred_at')->paginate(School::perPage())->withQueryString();
        AuditLog::record('discipline_list', null, [], [], 'Viewed the discipline list');

        return view('discipline.index', compact('incidents', 'q', 'status'));
    }

    public function create(Request $request)
    {
        $ids = $this->scope($request->user());
        $students = Student::where('status', 'active')->when($ids !== null, fn ($w) => $w->whereIn('id', $ids))
            ->orderBy('last_name')->orderBy('first_name')->limit(2000)->get(['id', 'first_name', 'last_name', 'student_no']);

        return view('discipline.form', ['incident' => new DisciplineIncident(['occurred_at' => now()]), 'students' => $students]);
    }

    public function store(Request $request)
    {
        $d = $this->validated($request);
        $this->authorizeStudent($request->user(), (int) $d['student_id']);
        $i = DisciplineIncident::create($d + ['recorded_by' => $request->user()->id, 'status' => 'open']);

        return redirect()->route('discipline.show', $i)->with('ok', 'Incident recorded.');
    }

    public function show(Request $request, DisciplineIncident $incident)
    {
        $this->authorizeStudent($request->user(), $incident->student_id);
        $incident->load('student', 'recorder');
        AuditLog::record('discipline_view', $incident, [], [], 'Viewed discipline record of '.$incident->student->full_name);
        $history = DisciplineIncident::where('student_id', $incident->student_id)->where('id', '!=', $incident->id)->latest('occurred_at')->limit(20)->get();

        return view('discipline.show', compact('incident', 'history'));
    }

    public function edit(Request $request, DisciplineIncident $incident)
    {
        $this->authorizeStudent($request->user(), $incident->student_id);
        AuditLog::record('discipline_view', $incident, [], [], 'Opened discipline record for editing');

        return view('discipline.form', ['incident' => $incident->load('student'), 'students' => collect([$incident->student])]);
    }

    public function update(Request $request, DisciplineIncident $incident)
    {
        $this->authorizeStudent($request->user(), $incident->student_id);
        $d = $this->validated($request, $incident);
        $incident->update($d);

        return redirect()->route('discipline.show', $incident)->with('ok', 'Incident updated.');
    }

    /** Close the case with the short summary the parent will see. */
    public function resolve(Request $request, DisciplineIncident $incident)
    {
        $this->authorizeStudent($request->user(), $incident->student_id);
        $d = $request->validate(['parent_summary' => 'required|string|max:1000']);
        $incident->update(['status' => 'resolved', 'resolved_at' => now(), 'parent_summary' => $d['parent_summary']]);

        return back()->with('ok', 'Marked resolved. Parents can now see the summary.');
    }

    public function destroy(Request $request, DisciplineIncident $incident)
    {
        abort_unless($request->user()->hasRole(Role::ADMIN, Role::GUIDANCE), 403);
        $incident->delete();

        return redirect()->route('discipline.index')->with('ok', 'Incident deleted.');
    }

    /** Parent / student portal: resolved incidents only, summary fields only. */
    public function portal(Request $request)
    {
        $u = $request->user();
        $ids = $u->role === Role::PARENT ? $u->children()->pluck('students.id') : Student::where('user_id', $u->id)->pluck('id');
        $incidents = DisciplineIncident::with('student:id,first_name,last_name')->whereIn('student_id', $ids)->where('status', 'resolved')
            ->latest('occurred_at')->paginate(25, ['id', 'student_id', 'occurred_at', 'category', 'sanction', 'sanction_from', 'sanction_until', 'parent_summary', 'resolved_at']);

        return view('discipline.portal', compact('incidents'));
    }

    private function validated(Request $request, ?DisciplineIncident $existing = null): array
    {
        $d = $request->validate([
            'student_id' => [$existing ? 'nullable' : 'required', 'integer', 'exists:students,id'],
            'occurred_at' => 'required|date|before_or_equal:now',
            'category' => ['required', Rule::in(array_keys(DisciplineIncident::CATEGORIES))],
            'location' => 'nullable|string|max:120',
            'description' => 'required|string|max:5000',
            'sanction' => ['nullable', Rule::in(array_keys(DisciplineIncident::SANCTIONS))],
            'sanction_details' => 'nullable|string|max:2000',
            'sanction_from' => 'nullable|date',
            'sanction_until' => 'nullable|date|after_or_equal:sanction_from',
        ]);
        if ($existing) {
            unset($d['student_id']); // the student of a record never changes
        }

        return $d;
    }
}
