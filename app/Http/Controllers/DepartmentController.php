<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Subject;
use App\Services\Departments;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Phase 10: Manage → Departments (same editor as the setup wizard). JSON for the editor's actions. */
class DepartmentController extends Controller
{
    public function index()
    {
        return view('admin.departments', ['departments' => Departments::list(), 'people' => Departments::people()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'kind' => ['required', Rule::in(array_keys(Department::KINDS))]]);
        $dept = Departments::add(trim($d['name']), $d['kind']);

        return response()->json(['ok' => __('departments.added'), 'id' => $dept->id]);
    }

    public function update(Request $r, Department $department)
    {
        $d = $r->validate(['name' => 'sometimes|required|string|max:120', 'head_id' => 'sometimes|nullable|integer|exists:users,id']);
        if (array_key_exists('name', $d)) {
            Departments::rename($department, trim($d['name']));
        }
        if (array_key_exists('head_id', $d)) {
            Departments::setHead($department, $d['head_id'] ? (int) $d['head_id'] : null);
        }

        return response()->json(['ok' => __('departments.saved'), 'multi' => Departments::multiHeads()]);
    }

    public function reorder(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array|max:500', 'ids.*' => 'integer|exists:departments,id']);
        Departments::reorder($d['ids']);

        return response()->json(['ok' => __('departments.reordered')]);
    }

    public function destroy(Request $r, Department $department)
    {
        $d = $r->validate(['move_to' => 'nullable|integer|exists:departments,id']);
        $n = Departments::remove($department, isset($d['move_to']) ? (int) $d['move_to'] : null);

        return response()->json(['ok' => __('departments.removed', ['n' => $n])]);
    }

    public function autoMap()
    {
        [$mapped, $left] = Departments::autoMap();

        return response()->json(['ok' => __('departments.mapped', ['n' => $mapped, 'left' => $left])]);
    }

    public function assignSubject(Request $r, Subject $subject)
    {
        $d = $r->validate(['department_id' => 'nullable|integer|exists:departments,id']);
        $subject->update(['department_id' => $d['department_id'] ?? null]);

        return response()->json(['ok' => __('departments.saved')]);
    }
}
