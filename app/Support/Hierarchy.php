<?php

namespace App\Support;

use App\Models\ClassSubject;
use App\Models\Department;
use App\Models\Setting;
use App\Models\Subject;
use App\Models\User;

/**
 * Section 1.7: the role tree shown in the wizard and Settings, with DepEd and CHED presets.
 * Presets only supply titles and starter departments; everything stays editable.
 */
class Hierarchy
{
    public const PRESETS = [
        'deped' => [
            'name' => 'DepEd (K to 12)',
            'levels' => ['Superadmin', 'Principal', 'Head teachers and master teachers', 'Teachers', 'Registrar, finance, HR, guard, clinic, library and other staff', 'Students and parents'],
            'kind' => 'area',
            'departments' => ['English', 'Filipino', 'Mathematics', 'Science', 'Araling Panlipunan', 'MAPEH', 'Technology and Livelihood Education', 'Edukasyon sa Pagpapakatao', 'Senior High School'],
        ],
        'ched' => [
            'name' => 'CHED (college)',
            'levels' => ['Superadmin', 'Dean', 'Department chairs and program heads', 'Faculty', 'Registrar, finance, HR, guard, clinic, library and other staff', 'Students and parents'],
            'kind' => 'college',
            'departments' => ['College of Arts and Sciences', 'College of Business and Accountancy', 'College of Education', 'College of Engineering', 'College of Information Technology'],
        ],
        'custom' => [
            'name' => 'Our own titles',
            'levels' => ['Superadmin', 'Head of school', 'Heads of department', 'Teachers', 'Other school staff', 'Students and parents'],
            'kind' => 'department',
            'departments' => [],
        ],
    ];

    public const TEACHER_ASSIGN = [
        'heads' => 'Heads assign teachers in their own department (recommended)',
        'principal' => 'Only the principal or dean',
        'admin' => 'Only the Superadmin',
    ];

    /** The saved "who may assign teachers to subjects" policy (1.7). */
    public static function teacherAssignBy(): string
    {
        $v = (string) Setting::get('teacher_assign_by');

        return isset(self::TEACHER_ASSIGN[$v]) ? $v : 'heads';
    }

    /**
     * May this user put a teacher on (or take one off) a subject? Superadmin always may; "principal" adds the
     * principal and dean; "heads" also adds the head of the department the subject belongs to.
     */
    public static function canAssignTeacher(User $u, ClassSubject|Subject $class): bool
    {
        if ($u->hasRole(Role::ADMIN)) {
            return true;
        }
        $policy = self::teacherAssignBy();
        if ($policy === 'admin') {
            return false;
        }
        if ($u->hasRole(Role::PRINCIPAL, Role::DEAN)) {
            return true;
        }
        if ($policy !== 'heads') {
            return false;
        }
        $deptId = $class instanceof ClassSubject ? $class->subject?->department_id : $class->department_id;
        $headed = PerRequest::remember('hierarchy.headed.'.$u->id, fn () => Department::where('head_id', $u->id)->pluck('id')->map(fn ($id) => (int) $id)->all());

        return $deptId !== null && in_array((int) $deptId, $headed, true);
    }

    public static function preset(): string
    {
        $p = (string) Setting::get('hierarchy_preset');

        return isset(self::PRESETS[$p]) ? $p : (! School::offersBasic() ? 'ched' : 'deped');
    }

    /** @return list<string> */
    public static function levels(): array
    {
        $saved = json_decode((string) Setting::get('hierarchy_titles'), true);

        return is_array($saved) && count($saved) === 6 ? $saved : self::PRESETS[self::preset()]['levels'];
    }

    /** Adds the preset's starter departments that do not exist yet. Never deletes. Returns how many were added. */
    public static function seedDepartments(string $preset): int
    {
        $p = self::PRESETS[$preset];
        $n = 0;
        foreach ($p['departments'] as $name) {
            if (! Department::where('name', $name)->exists()) {
                Department::create(['name' => $name, 'kind' => $p['kind']]);
                $n++;
            }
        }

        return $n;
    }
}
