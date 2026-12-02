<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Support\ParentAccess;
use App\Support\Role;
use Illuminate\Http\Request;

/** The student (from My profile) or the admin/registrar (from the student profile) sets what each parent may see and do, and who pays. */
class ParentAccessController extends Controller
{
    public function update(Request $request, Student $student)
    {
        $u = $request->user();
        abort_unless($u->hasRole(Role::ADMIN, Role::REGISTRAR) || ($u->role === Role::STUDENT && $student->user_id === $u->id), 403);
        $d = $request->validate(['payer' => 'nullable|in:parent,student,both', 'access' => 'array', 'access.*' => 'array', 'access.*.*' => 'string|max:20']);
        $access = collect((array) ($d['access'] ?? []))->mapWithKeys(fn ($list, $gid) => [(int) $gid => (array) $list])->all();
        ParentAccess::apply($student, $access, $d['payer'] ?? null);

        return back()->with('ok', __('parents.saved'));
    }
}
