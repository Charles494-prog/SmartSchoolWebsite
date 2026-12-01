<?php

namespace App\Http\Controllers;

use App\Models\ClassSubject;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\User;
use App\Support\Hierarchy;
use App\Support\Role;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Teacher assignment screen for principals, deans and department heads (per the teacher_assign_by policy). */
class TeacherAssignmentController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $data = $request->validate(['q' => 'nullable|string|max:60', 'unassigned' => 'nullable|boolean']);
        $classes = ClassSubject::with('subject', 'teacher', 'section.gradeLevel')
            ->whereHas('section', fn ($s) => $s->where('school_year_id', SchoolYear::current()?->id))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->whereHas('subject', fn ($s) => $s->where('name', 'like', '%'.$term.'%')))
            ->when($data['unassigned'] ?? false, fn ($q) => $q->whereNull('teacher_id'))
            ->get()
            ->filter(fn ($c) => Hierarchy::canAssignTeacher($u, $c))
            ->sortBy(fn ($c) => $c->subject->name.' '.$c->section->label())
            ->values();
        abort_unless($u->hasRole(Role::ADMIN, Role::PRINCIPAL, Role::DEAN, Role::HEAD) || Department::where('head_id', $u->id)->exists(), 403);

        $page = max(1, (int) $request->query('page', 1));

        return view('teacher-assignments.index', [
            'classes' => new LengthAwarePaginator($classes->forPage($page, 30)->values(), $classes->count(), 30, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'teachers' => User::where('role', Role::TEACHER)->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'policy' => Hierarchy::teacherAssignBy(),
        ]);
    }
}
