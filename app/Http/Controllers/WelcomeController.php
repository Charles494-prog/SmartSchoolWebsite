<?php

namespace App\Http\Controllers;

use App\Models\SchoolService;
use App\Models\User;
use App\Services\AccountSetup;
use App\Support\Nav;
use App\Support\ParentAccess;
use App\Support\Role;
use App\Support\School;
use Illuminate\Http\Request;

/**
 * Personal first-time setup for everyone except the Superadmin (who has the school setup).
 * Each role gets its own questions; the menu can be trimmed, but never below what the admin made required.
 */
class WelcomeController extends Controller
{
    public static function steps(User $u): array
    {
        $steps = ['hello' => 'Welcome', 'look' => 'Look & start page', 'menu' => 'Your menu'];
        if ($u->role === Role::STUDENT) {
            $steps += (School::allows('classwork') ? ['classes' => 'My classes'] : []) + ['parents' => 'Parents'];
        }
        if ($u->role === Role::TEACHER) {
            $steps['teaching'] = 'Teaching';
        }
        if ($u->role === Role::REGISTRAR) {
            $steps['services'] = 'Documents';
        }
        if ($u->role === Role::PARENT) {
            $steps['family'] = 'Updates';
        }

        return $steps + ['done' => 'Done'];
    }

    public function show(Request $request)
    {
        $u = $request->user();
        abort_if($u->role === Role::ADMIN, 404);
        $features = collect(Nav::full($u))->flatten(1)->unique('label')->values();
        $locked = Nav::locked($u->role);
        $student = $u->role === Role::STUDENT ? $u->student : null;
        $parents = $student ? $student->guardians()->withPivot('access')->with('user')->get() : collect();

        return view('welcome.wizard', [
            'u' => $u, 'steps' => self::steps($u), 'features' => $features, 'locked' => $locked, 'hidden' => (array) $u->pref('hidden', []),
            'starts' => $features->filter(fn ($f) => ! in_array($f['label'], ['How it works'], true))->values(),
            'online' => School::allows('classwork'), 'parents' => $parents, 'student' => $student,
        ]);
    }

    public function save(Request $request)
    {
        $u = $request->user();
        abort_if($u->role === Role::ADMIN, 404);
        $labels = collect(Nav::full($u))->flatten(1)->pluck('label')->all();
        $d = $request->validate([
            'theme' => 'nullable|in:light,dark,system', 'start' => 'nullable|string|max:80',
            'hidden' => 'array', 'hidden.*' => 'string',
            'hide_turned_in' => 'boolean', 'todo_home' => 'boolean', 'live_reports' => 'boolean', 'payer' => 'nullable|in:parent,student,both',
            'notify_submissions' => 'boolean', 'notify_grades' => 'boolean', 'notify_attendance' => 'boolean',
            'access' => 'array', 'access.*' => 'array', 'new_access' => 'array',
            'parent_name' => 'nullable|max:120', 'parent_phone' => 'nullable|max:30', 'parent_email' => 'nullable|email|max:150', 'parent_relationship' => 'nullable|max:40',
        ]);
        $hidden = array_values(array_diff(array_intersect($d['hidden'] ?? [], $labels), Nav::locked($u->role)));
        $paused = array_diff((array) $u->pref('hidden', []), $labels);
        $classwork = School::allows('classwork') ? [
            'hide_turned_in' => $request->boolean('hide_turned_in'), 'todo_home' => $request->boolean('todo_home', true), 'live_reports' => $request->boolean('live_reports'),
        ] : [];
        $prefs = array_merge($u->preferences ?? [], $classwork, [
            'theme' => $d['theme'] ?? 'system', 'start' => in_array($d['start'] ?? '', $labels, true) ? $d['start'] : 'Home', 'hidden' => array_values(array_unique([...$hidden, ...$paused])),
            'notify_submissions' => $request->boolean('notify_submissions', true),
            'notify_grades' => $request->boolean('notify_grades', true), 'notify_attendance' => $request->boolean('notify_attendance', true),
        ]);
        $u->update(['preferences' => $prefs, 'onboarded_at' => now()]);
        if ($u->role === Role::REGISTRAR) {
            foreach ((array) $request->input('svc', []) as $row) {
                if (filled($row['name'] ?? null)) {
                    SchoolService::updateOrCreate(['name' => $row['name']], ['fee' => (float) ($row['fee'] ?? 0), 'days' => (int) ($row['days'] ?? 3), 'is_active' => ! empty($row['on'])]);
                }
            }
        }

        $keys = array_keys(ParentAccess::LABELS);
        $clean = fn ($list) => array_values(array_intersect((array) $list, $keys));
        // A student invites a parent: the account is made here and linked to the student.
        $msg = 'All set! You can change any of this later in My profile → Personal setup.';
        if ($u->role === Role::STUDENT && ! empty($d['parent_email']) && ($student = $u->student) && School::allows('parent_accounts')) {
            [$how, $parent] = AccountSetup::inviteParent($student, $d['parent_email'], $d['parent_name'] ?? null, $d['parent_phone'] ?? null, $d['parent_relationship'] ?? null, $d['new_access'] ?? $keys);
            $msg = match ($how) {
                'linked' => __('accounts.parent_linked', ['name' => $parent->name]),
                'invited' => __('accounts.parent_invited', ['email' => $d['parent_email']]),
                default => __('accounts.parent_not_sent'),
            };
        }

        // What each parent may see and do, and who pays – saved after a new parent is linked so it covers them too.
        if ($u->role === Role::STUDENT && ($student = $u->student)) {
            $access = collect((array) ($d['access'] ?? []))->mapWithKeys(fn ($list, $gid) => [(int) $gid => (array) $list])->all();
            ParentAccess::apply($student->fresh(), $access, $d['payer'] ?? null);
        }

        return redirect($this->startUrl($u->fresh()))->with('ok', $msg);
    }

    /** Where this person wants to land. */
    public function startUrl(User $u): string
    {
        $item = collect(Nav::for($u))->flatten(1)->firstWhere('label', $u->pref('start', 'Home'));

        return $item['url'] ?? route('dashboard');
    }
}
