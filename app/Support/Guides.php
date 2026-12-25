<?php

namespace App\Support;

use App\Models\Application;
use App\Models\ClassSubject;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeSubmission;
use App\Models\PaymentProof;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Approvals;
use Illuminate\Support\Facades\Route;

/**
 * Task-based "How it works" guides, as data. Text lives in lang/{en,fil}/guides.php under items.<key>.
 * Each guide: the guide role it belongs to, an icon, and one or more [menu label, route, params] choices –
 * the first one present in the person's menu (App\Support\Nav) is used for "Open it" and "Show me".
 */
final class Guides
{
    /** Guide role => roles in App\Support\Role that use it. "leader" covers principal, dean and heads. */
    public const GUIDE_ROLES = [
        'admin' => [Role::ADMIN],
        'leader' => [Role::PRINCIPAL, Role::DEAN, Role::HEAD],
        'teacher' => [Role::TEACHER],
        'registrar' => [Role::REGISTRAR],
        'cashier' => [Role::CASHIER],
        'guard' => [Role::GUARD],
        'clinic' => [Role::NURSE],
        'library' => [Role::LIBRARIAN],
        'hr' => [Role::HR],
        'parent' => [Role::PARENT],
        'student' => [Role::STUDENT],
    ];

    /** key => [guide role, icon, [[menu label, route, params], ...]] */
    public const ITEMS = [
        'admin.setup' => ['admin', 'settings', [['School settings', 'settings.edit', []]]],
        'admin.accounts' => ['admin', 'shield', [['User accounts', 'crud.index', ['users']]]],
        'admin.modules' => ['admin', 'layers', [['Modules', 'modules.edit', []]]],
        'admin.backups' => ['admin', 'database', [['Backups', 'backups.index', []]]],

        'leader.sign' => ['leader', 'check-square', [['Sign Mode', 'sign.index', []]]],
        'leader.grades' => ['leader', 'book-open', [['Grade approvals', 'approvals.index', []]]],
        'leader.teachers' => ['leader', 'users', [['Assign teachers', 'teacher-assignments.index', []]]],

        'teacher.grades' => ['teacher', 'book-open', [['My classes', 'assignments.index', []], ['My classes & grades', 'gradebook.index', []]]],
        'teacher.attendance' => ['teacher', 'check-square', [['Advisory monitor', 'attendance.advisory', []]]],
        'teacher.warnings' => ['teacher', 'alert', [['Early warnings', 'early-warning.index', []]]],

        'registrar.applications' => ['registrar', 'inbox', [['Applications', 'applications.index', []]]],
        'registrar.sections' => ['registrar', 'layers', [['Classes & sections', 'sections.index', []]]],
        'registrar.qr' => ['registrar', 'qr', [['QR ID cards', 'qr.cards', []]]],
        'registrar.approvals' => ['registrar', 'check-square', [['Grade approvals', 'approvals.index', []]]],

        'cashier.payment' => ['cashier', 'wallet', [['Transactions', 'finance.index', []]]],
        'cashier.fees' => ['cashier', 'tag', [['Fees', 'crud.index', ['fee-items']]]],
        'cashier.online' => ['cashier', 'receipt', [['Online payments', 'finance.proofs', []]]],

        'guard.scan' => ['guard', 'qr', [['Gate scanner', 'attendance.scan', []]]],
        'guard.visitors' => ['guard', 'users', [['Visitors', 'gate.visitors', []]]],

        'clinic.visit' => ['clinic', 'heart', [['Clinic', 'crud.index', ['clinic-visits']]]],
        'clinic.student' => ['clinic', 'users', [['Students', 'students.index', []]]],

        'library.borrow' => ['library', 'library', [['Library', 'library.index', []]]],

        'hr.employees' => ['hr', 'briefcase', [['Employees', 'crud.index', ['employees']]]],
        'hr.payroll' => ['hr', 'banknote', [['Payroll', 'payroll.index', []]]],

        'parent.grades' => ['parent', 'award', [['Grades', 'portal.grades', []]]],
        'parent.attendance' => ['parent', 'check-square', [['Attendance', 'portal.attendance', []]]],
        'parent.payments' => ['parent', 'wallet', [['Payments', 'portal.account', []]]],

        'student.classes' => ['student', 'clipboard', [['My classes', 'portal.classes', []]]],
        'student.grades' => ['student', 'award', [['Grades', 'portal.grades', []]]],
        'student.schedule' => ['student', 'clock', [['Class schedule', 'portal.schedule', []]]],
    ];

    /** Guide roles for an account role (a "preview" for See it as). */
    public static function rolesForRole(string $role): array
    {
        return array_keys(array_filter(self::GUIDE_ROLES, fn ($roles) => in_array($role, $roles, true)));
    }

    /** The effective person's guide roles. A teacher who heads a department gets both teacher and leader. */
    public static function rolesFor(User $u): array
    {
        $roles = self::rolesForRole($u->role);
        if ($u->role === Role::TEACHER && $u->id && Department::where('head_id', $u->id)->exists()) {
            $roles[] = 'leader';
        }

        return $roles;
    }

    /** Raw guides for some guide roles (no menu check). Each: key, role, icon, choices. */
    public static function forGuideRoles(array $guideRoles): array
    {
        $out = [];
        foreach (self::ITEMS as $key => [$role, $icon, $choices]) {
            if (in_array($role, $guideRoles, true)) {
                $out[] = ['key' => $key, 'role' => $role, 'icon' => $icon, 'choices' => $choices];
            }
        }

        return $out;
    }

    /**
     * Guides this person can actually use: only those whose menu item is in their menu (so a turned-off
     * module hides its guide), with the "Open it" url and the menu path ("Group → Item").
     */
    public static function for(User $u): array
    {
        $paths = [];
        foreach (Nav::for($u) as $group => $items) {
            foreach ($items as $i) {
                $paths[$i['label']] ??= $group;
            }
        }

        $out = [];
        // Sign Mode and Grade approvals only open for final approvers and heads who actually head a department.
        $canSign = $u->hasRole(...Approvals::FINAL_ROLES) || ($u->id && Department::where('head_id', $u->id)->exists());
        foreach (self::forGuideRoles(self::rolesFor($u)) as $g) {
            if (in_array($g['key'], ['leader.sign', 'leader.grades'], true) && ! $canSign) {
                continue;
            }
            foreach ($g['choices'] as [$label, $route, $params]) {
                if (array_key_exists($label, $paths) && Route::has($route)) {
                    $out[] = self::present($g, $label, $route, $params, $paths[$label]);
                    break;
                }
            }
        }

        return $out;
    }

    /** A guide for preview (See it as): first choice, no menu check, no link. */
    public static function preview(string $role): array
    {
        return array_map(fn ($g) => self::present($g, $g['choices'][0][0], null, [], null), self::forGuideRoles(self::rolesForRole($role)));
    }

    private static function present(array $g, string $label, ?string $route, array $params, ?string $group): array
    {
        $t = 'guides.items.'.str_replace('.', '_', $g['key']);
        $steps = trans(trans()->has(School::payText($t.'.steps')) ? School::payText($t.'.steps') : $t.'.steps');

        return [
            'key' => $g['key'],
            'role' => $g['role'],
            'icon' => $g['icon'],
            'nav' => $label,
            'title' => __($t.'.title'),
            'why' => __($t.'.why'),
            'steps' => is_array($steps) ? array_values($steps) : [],
            'where' => ($group ? Nav::t($group).' → ' : '').Nav::t($label),
            'url' => $route ? route($route, $params) : null,
        ];
    }

    /** Roles that have no guide of their own (they get "Your menu"). */
    public static function hasGuide(User $u): bool
    {
        return self::rolesFor($u) !== [];
    }

    /**
     * Admin school map: who does what, in order, with cheap live counts (one query each) and blockers.
     * Each lane: key, who, steps [[key, count, url, blocker|null]].
     */
    public static function schoolMap(): array
    {
        $sy = SchoolYear::current()?->id;
        $url = fn ($r, $p = []) => Route::has($r) ? route($r, $p) : null;
        $sections = Section::where('school_year_id', $sy);
        $noAdviser = (clone $sections)->whereNull('adviser_id')->count();
        $classes = ClassSubject::whereIn('section_id', (clone $sections)->select('id'));
        $noTeacher = (clone $classes)->whereNull('teacher_id')->count();
        $notInSection = Enrollment::where('school_year_id', $sy)->where('status', 'enrolled')->whereNull('section_id')->count();

        $academic = [
            ['admissions', Application::whereIn('status', ['pending', 'for_review'])->count(), $url('applications.index'), null],
            ['enrollment', Enrollment::where('school_year_id', $sy)->where('status', 'enrolled')->count(), $url('students.index'),
                $notInSection ? trans_choice('guides.map.blocker_no_section', $notInSection, ['n' => $notInSection]) : null],
            ['sections', (clone $sections)->count(), $url('sections.index'),
                $noAdviser ? trans_choice('guides.map.blocker_no_adviser', $noAdviser, ['n' => $noAdviser]) : null],
            ['classes', (clone $classes)->count(), $url('sections.index'),
                $noTeacher ? trans_choice('guides.map.blocker_no_teacher', $noTeacher, ['n' => $noTeacher]) : null],
            ['grades', GradeSubmission::where('status', 'submitted')->count(), $url('approvals.index'), null],
            ['report_cards', null, $url('honors'), null],
        ];

        $lanes = [['key' => 'academic', 'who' => 'registrar', 'steps' => $academic]];
        if (School::module('finance')) {
            $lanes[] = ['key' => 'finance', 'who' => 'cashier', 'steps' => [
                ['fees', null, $url('crud.index', ['fee-items']), null],
                ['payments', School::module('online_payments') ? PaymentProof::where('status', 'pending')->count() : null, $url('finance.index'), null],
            ]];
        }
        if (School::module('document_requests')) {
            $lanes[] = ['key' => 'documents', 'who' => 'registrar', 'steps' => [
                ['requests', ServiceRequest::whereIn('status', ['paid', 'processing'])->count(), $url('services.manage'), null],
            ]];
        }

        return $lanes;
    }

    /** Roles an admin can preview with "See it as". */
    public static function previewRoles(): array
    {
        $out = [];
        foreach (self::GUIDE_ROLES as $g => $roles) {
            $out[$roles[0]] = Role::label($roles[0]);
        }

        return $out;
    }
}
