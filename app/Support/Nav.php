<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\Application;
use App\Models\Assignment;
use App\Models\Department;
use App\Models\GeneratedForm;
use App\Models\GradeSubmission;
use App\Models\PaymentProof;
use App\Models\ScholarshipApplication;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\Approvals;
use App\Services\ClassCards;

/**
 * The menu, in plain words. Each item: label, url, active, icon, desc (shown on the home tiles), color.
 */
class Nav
{
    /** Features each role can never hide (the admin can change this in Settings → Personal setup). */
    public const LOCKED_DEFAULT = [
        'guard' => ['Gate scanner'], 'bookstore' => ['Bookstore'], 'teacher' => ['My classes & grades', 'My classes', 'Advisory attendance'], 'cashier' => ['Transactions'],
        'student' => ['Grades', 'My classes'], 'parent' => ['Grades'], 'registrar' => ['Applications', 'Students', 'Grade approvals'], 'nurse' => ['Clinic'],
        'guidance' => ['Guidance'], 'librarian' => ['Library'], 'hr' => ['Payroll', 'Employees'],
    ];

    public static function locked(string $role): array
    {
        $set = json_decode((string) Setting::get('locked_features'), true);

        return array_merge(['Home', 'How it works'], is_array($set) && isset($set[$role]) ? $set[$role] : (self::LOCKED_DEFAULT[$role] ?? []));
    }

    /** Classwork and quizzes with a due date the student hasn't turned in yet (same rule as the Home to-do list). */
    private static function pendingWork(User $u): int
    {
        $section = $u->student?->currentEnrollment()?->section_id;

        return $section ? Assignment::whereNotNull('due_at')
            ->whereHas('classSubject', fn ($q) => $q->where('section_id', $section))
            ->whereDoesntHave('submissions', fn ($q) => $q->where('student_id', $u->student->id))->count() : 0;
    }

    /** Bookstore orders approved or ready that still have something left to pay (one query). */
    private static function ordersToPay(): int
    {
        return ShopOrder::whereIn('status', ['approved', 'preparing', 'ready'])->whereHas('charge', fn ($q) => $q->where('is_void', false)
            ->whereRaw('amount > (select coalesce(sum(pa.amount), 0) from payment_allocations pa join payments p on p.id = pa.payment_id and p.is_void = 0 where pa.account_charge_id = account_charges.id)'))->count();
    }

    /** The menu with the person's own hidden features taken out (never the locked ones). */
    public static function for(User $u): array
    {
        $all = self::full($u);
        $hide = array_diff((array) $u->pref('hidden', []), self::locked($u->role));
        if (! $hide || $u->role === Role::ADMIN) {
            return $all;
        }

        return collect($all)->map(fn ($items) => array_values(array_filter($items, fn ($i) => ! in_array($i['label'], $hide, true))))->filter()->all();
    }

    /** Every feature this role can use (before personal choices). */
    public static function full(User $u): array
    {
        $r = $u->role;
        $is = fn (string ...$roles) => in_array($r, $roles, true);
        $item = fn (string $label, string $route, string $icon, string $desc, string $color = 'indigo', string|array $pattern = '') => [
            'label' => $label, 'url' => route($route), 'active' => request()->routeIs($pattern ?: $route), 'icon' => $icon, 'desc' => $desc, 'color' => $color,
        ];
        $crud = fn (string $label, string $slug, string $icon, string $desc, string $color = 'slate') => [
            'label' => $label, 'url' => route('crud.index', $slug), 'active' => request()->route('resource') === $slug, 'icon' => $icon, 'desc' => $desc, 'color' => $color,
        ];

        if ($is(Role::STUDENT, Role::PARENT)) {
            $may = fn (string $what) => $r !== Role::PARENT || ParentAccess::anyChild($u, $what);

            // Grouped by office, so families know who handles what.
            return array_filter([
                '' => [$item('Home', 'portal', 'home', 'Summary and news')],
                'My classes' => array_values(array_filter([
                    $may('grades') ? $item('Grades', 'portal.grades', 'award', 'Grades per subject and report card', 'amber') : null,
                    $may('attendance') ? $item('Attendance', 'portal.attendance', 'check-square', 'Days present, late and absent', 'emerald') : null,
                    $may('schedule') ? $item('Class schedule', 'portal.schedule', 'clock', 'Weekly timetable', 'sky') : null,
                    $r === Role::STUDENT && School::offers('tertiary') ? $item('Enlist in classes', 'portal.enlist', 'list', 'Pick your college classes or block for the term', 'indigo', 'portal.enlist*') : null,
                    School::allows('classwork') ? $item('My classes', 'portal.classes', 'clipboard', 'Class cards: announcements, documents and work', 'violet', 'portal.class*') + ['badge' => $r === Role::STUDENT ? self::pendingWork($u) : 0] : null,
                ])),
                'Finance' => School::module('finance') && $may('pay') ? [$item('Payments', 'portal.account', 'wallet', School::module('online_payments') ? 'Balance, pay online, receipts' : 'Balance and receipts', 'rose')] : [],
                'Registrar' => [
                    ...(School::module('document_requests') ? [$item('Request documents', 'portal.services', 'file', 'TOR, certificates and other documents', 'sky', 'portal.services*'), $item('My requests', 'portal.requests', 'list', 'Where each requested document is now', 'sky', 'portal.requests')] : []),
                    $item('Print ID card', 'portal.id', 'qr', 'Your QR ID card for the gate and class', 'emerald'),
                    $item('Scholarships', 'portal.scholarships', 'award', 'Apply for a scholarship and see the result', 'amber', 'portal.scholarships*'),
                    ...($r === Role::PARENT && School::allows('conferences') ? [$item('Teacher conferences', 'portal.conferences', 'calendar', 'Book a meeting with a teacher', 'sky', 'portal.conferences*')] : []),
                    ...(School::allows('discipline') ? [$item('Conduct', 'portal.discipline', 'shield', 'Resolved conduct notes from the school', 'slate')] : []),
                ],
                'Bookstore' => School::module('bookstore') ? [$item('Bookstore', 'portal.shop', 'tag', 'Order books, uniforms and school merch', 'amber')] : [],
                'School news' => [
                    $item('Announcements', 'announcements.index', 'megaphone', 'News from the school', 'indigo', 'announcements.*') + ['badge' => Announcement::unreadCount($u)],
                    $item('Calendar', 'calendar', 'calendar', 'Holidays, exams and events', 'sky'),
                ],
                'Help' => [$item('How it works', 'guide', 'sparkles', 'How to use this portal', 'violet')],
            ]);
        }

        if ($is(Role::BOOKSTORE)) {
            return ['' => [
                $item('Home', 'dashboard', 'home', 'Overview'),
                $item('Bookstore', 'shop.manage', 'tag', 'Approve orders, release items, post merch', 'amber', 'shop.manage') + ['badge' => ShopOrder::where('status', 'placed')->count()],
                $item('Announcements', 'announcements.index', 'megaphone', 'News from the school', 'indigo', 'announcements.*') + ['badge' => Announcement::unreadCount($u)],
            ]];
        }

        if ($is(Role::GUARD)) {
            return ['' => [
                $item('Gate scanner', 'attendance.scan', 'qr', 'Scan students in and out at the gate', 'emerald'),
                ...(School::module('gate') ? [$item('Visitors', 'gate.visitors', 'users', 'Visitor passes and logbook', 'emerald', 'gate.*')] : []),
            ]];
        }

        $g = ['' => [$item('Home', 'dashboard', 'home', 'Overview')]];
        if ($is(Role::ADMIN) && School::allows('mobile_app')) {
            $g[''][] = $item(trans('mobile.title', [], 'en'), 'mobile.invites.index', 'qr', trans('mobile.nav_hint', [], 'en')) + ['words' => __('mobile.search_words')];
        }

        // Principal / dean / heads: everything waiting for their signature in one place.
        $signCount = $is(Role::PRINCIPAL, Role::DEAN, Role::HEAD, Role::TEACHER, Role::ADMIN, Role::REGISTRAR) ? Approvals::pendingFor($u)->count() : 0;
        if ($is(Role::PRINCIPAL, Role::DEAN, Role::HEAD) || ($r === Role::TEACHER && Department::where('head_id', $u->id)->exists())) {
            // Same rule as SignModeController / GradeApprovalController: final approvers or an actual department head.
            $canSign = $u->hasRole(...Approvals::FINAL_ROLES) || Department::where('head_id', $u->id)->exists();
            $g['Leadership'] = array_values(array_filter([
                $canSign ? $item('Sign Mode', 'sign.index', 'check-square', 'Everything waiting for your approval, one at a time', 'emerald') + ['badge' => $signCount] : null,
                $canSign ? $item('Grade approvals', 'approvals.index', 'check-square', 'Grades by section and status', 'amber', 'approvals.*') : null,
                $is(Role::PRINCIPAL, Role::DEAN, Role::HEAD) && School::module('official_forms') ? $item('Forms to review', 'forms.review', 'file', 'Approve or return submitted school forms', 'emerald', 'forms.review') + ['badge' => GeneratedForm::where('status', 'submitted')->count()] : null,
                School::allows('classwork') ? $item('Class card imports', 'card-imports.index', 'inbox', 'Approve content copied into class cards', 'violet', 'card-imports.*') + ['badge' => ClassCards::pendingImportsFor($u)->count()] : null,
                $is(Role::PRINCIPAL, Role::DEAN) ? $item('Students', 'students.index', 'users', 'Find a student, profiles and guardians', 'indigo', 'students.*') : null,
                $is(Role::PRINCIPAL, Role::DEAN) ? $item('Students hub', 'students.hub', 'layers', 'What needs attention, and every student tool', 'indigo') : null,
                $is(Role::PRINCIPAL) ? $item('Scholarships', 'scholarships.index', 'award', 'Review scholarship applications', 'amber', 'scholarships.*') : null,
                $is(Role::PRINCIPAL, Role::DEAN) ? $item('Honor roll', 'honors', 'award', 'Ranking and honors per section', 'amber') : null,
                $is(Role::PRINCIPAL, Role::DEAN) ? $item('Timetable', 'timetable', 'clock', 'Weekly schedule by room, section or teacher', 'sky') : null,
                $is(Role::PRINCIPAL, Role::DEAN) ? $item('Departments and heads', 'departments.manage', 'layers', 'Learning areas or colleges, and who heads each') : null,
            ]));
        }

        $students = [];
        if ($is(Role::ADMIN, Role::REGISTRAR)) {
            $students[] = $item('Applications', 'applications.index', 'inbox', School::isLan() ? 'Review admission forms' : 'Review online admission forms', 'violet', 'applications.*') + ['badge' => Application::whereIn('status', ['pending', 'for_review'])->count()];
        }
        if ($is(Role::ADMIN, Role::REGISTRAR, Role::CASHIER, Role::NURSE, Role::GUIDANCE)) {
            $students[] = $item('Students', 'students.index', 'users', 'Find a student, profiles and guardians', 'indigo', 'students.*');
        }
        if ($is(Role::ADMIN, Role::REGISTRAR)) {
            $students[] = $item('Students hub', 'students.hub', 'layers', 'What needs attention, and every student tool', 'indigo');
            $students[] = $item('Scholarships', 'scholarships.index', 'award', 'Review scholarship applications', 'amber', 'scholarships.*') + ['badge' => ScholarshipApplication::where('status', 'pending')->count()];
            $students[] = $item('Classes & sections', 'sections.index', 'layers', 'Sections, teachers and schedules', 'sky', 'sections.*');
            if ($r === Role::REGISTRAR) {
                $students[] = $crud('Rooms', 'rooms', 'home', 'Classrooms and how many seats each has');
            }
            if (School::module('document_requests')) {
                $students[] = $item('Document requests', 'services.manage', 'file', 'TOR, certificates – set fees and release', 'sky', 'services.*') + ['badge' => ServiceRequest::whereIn('status', ['paid', 'processing'])->count()];
            }
            $students[] = $item('Enter learner IDs', 'students.lrn', 'key', 'Type or paste each student\'s learner ID (LRN)', 'indigo');
            $students[] = $item('QR ID cards', 'qr.cards', 'qr', 'Print students\' QR ID cards to hand out', 'emerald');
            $students[] = $item('Move up a grade', 'promotion.index', 'trending', 'End-of-year promotion', 'emerald', 'promotion.*');
            $students[] = $item('Assign sections', 'allocation.index', 'layers', 'Put a grade\'s students into sections (random, by choice or by hand)', 'emerald', 'allocation.*');
            $students[] = $crud('Transfers', 'transfers', 'repeat', 'Students who moved schools');
        }
        if ($students) {
            $g['Student management'] = $students;
        }

        $acad = [];
        if ($r === Role::REGISTRAR) {
            // Registrar: records only – approve submitted grades, keep schedules and subjects. No teaching tools.
            $acad[] = $item('Grade approvals', 'approvals.index', 'check-square', 'Approve grades teachers submitted', 'amber', ['approvals.*', 'gradebook.*']) + ['badge' => GradeSubmission::where('status', 'submitted')->count()];
            $acad[] = $item('Timetable', 'timetable', 'clock', 'Weekly schedule by room, section or teacher', 'sky');
        }
        if ($is(Role::TEACHER, Role::ADMIN)) {
            if ($r === Role::TEACHER && School::allows('classwork')) {
                // Online: one place per class – posts, classwork and its gradebook.
                $acad[] = $item('My classes', 'assignments.index', 'book-open', 'Class cards: posts, classwork and grades', 'amber', ['assignments.*', 'gradebook.*']);
            } else {
                $acad[] = $item($r === Role::TEACHER ? 'My classes & grades' : 'Grades', 'gradebook.index', 'book-open', 'Enter scores and compute grades', 'amber', 'gradebook.*');
                if (School::allows('classwork')) {
                    $acad[] = $item('Class cards', 'assignments.index', 'clipboard', 'Each class: posts, classwork and submissions', 'violet', 'assignments.*');
                }
            }
            if ($r === Role::ADMIN) {
                $acad[] = $item('Grade approvals', 'approvals.index', 'check-square', 'Approve grades teachers submitted', 'amber', 'approvals.*') + ['badge' => GradeSubmission::where('status', 'submitted')->count()];
                if (School::module('official_forms')) {
                    $acad[] = $item('Forms to review', 'forms.review', 'file', 'Approve or return submitted school forms', 'emerald', 'forms.review');
                }
            }
            $acad[] = $item('Honor roll', 'honors', 'award', 'Ranking and honors per section', 'amber');
            $acad[] = $item('Timetable', 'timetable', 'clock', 'Weekly schedule by room, section or teacher', 'sky');
        }
        if ($is(Role::ADMIN, Role::REGISTRAR)) {
            $acad[] = $crud('Subjects', 'subjects', 'book', 'Subjects and grading weights');
        }
        if ($acad) {
            $g[$r === Role::REGISTRAR ? 'Records' : 'Teaching'] = $acad;
        }

        if ($is(Role::TEACHER, Role::ADMIN)) {   // registrar keeps records, not attendance
            $g['Attendance'] = [
                // Teachers take attendance inside each class card; advisers monitor their section here.
                ...($r === Role::TEACHER ? [] : [$item('Daily attendance', 'attendance.sheet', 'check-square', 'Daily attendance list of a section', 'emerald', 'attendance.sheet')]),
                $item('Advisory monitor', 'attendance.advisory', 'users', 'Absences and lates of an advisory class across subjects', 'emerald'),
                $item('Attendance report', 'attendance.report', 'chart', 'Monthly summary per section', 'emerald'),
            ];
        }

        if ($is(Role::PRINCIPAL, Role::DEAN, Role::HEAD) || ($r === Role::TEACHER && Department::where('head_id', $u->id)->exists() && Hierarchy::teacherAssignBy() === 'heads')) {
            $g['Leadership'][] = $item('Assign teachers', 'teacher-assignments.index', 'users', 'Choose who teaches each subject this school year', 'indigo');
        }

        // Phase 12 modules
        if ($is(Role::ADMIN, Role::PRINCIPAL, Role::DEAN, Role::HEAD) && School::allows('substitution')) {
            $g['Attendance'][] = $item('Substitutes', 'substitutions.index', 'repeat', 'Mark a teacher absent and assign a free substitute', 'sky', 'substitutions.*');
        }
        if ($is(Role::TEACHER) && School::allows('substitution')) {
            $g['Attendance'][] = $item('My substitute classes', 'substitutions.mine', 'repeat', 'Classes you cover for an absent teacher', 'sky');
        }
        if ($is(Role::TEACHER) && School::allows('conferences')) {
            $g['Student support'][] = $item('Parent conferences', 'conferences.index', 'calendar', 'Open times parents can book', 'sky', 'conferences.*');
        }
        if ($is(Role::ADMIN, Role::GUIDANCE, Role::TEACHER) && School::allows('discipline')
            && ($r !== Role::TEACHER || Section::where('adviser_id', $u->id)->where('school_year_id', SchoolYear::current()?->id)->exists())) {
            $g['Student support'][] = $item('Discipline', 'discipline.index', 'shield', 'Incidents and sanctions (confidential)', 'rose', 'discipline.*');
        }

        if ($is(Role::ADMIN) && School::module('gate')) {
            $g['Gate'] = [$item('QR scanner', 'attendance.scan', 'qr', 'Students in and out at the gate', 'emerald'), $item('Visitors', 'gate.visitors', 'users', 'Visitor passes and logbook', 'emerald', 'gate.*')];
        }

        if ($is(Role::CASHIER, Role::ADMIN) && School::module('finance')) {
            $g['Finance'] = [
                $item('Transactions', 'finance.index', 'wallet', 'Find a student, take a payment, receipts and balances', 'rose', ['finance.index', 'finance.show', 'finance.ledger', 'finance.payments', 'finance.overdue']),
                ...(School::module('online_payments') ? [$item('Online payments', 'finance.proofs', 'receipt', 'Check payments families sent online', 'emerald', 'finance.proofs*') + ['badge' => PaymentProof::where('status', 'pending')->count()]] : []),
                ...(School::module('document_requests') ? [$item('Document requests to pay', 'finance.requests', 'file', 'Confirm document fees so the registrar can start', 'sky', 'finance.requests') + ['badge' => ServiceRequest::where('status', 'requested')->whereNotNull('account_charge_id')->count()]] : []),
                ...(School::module('bookstore') ? [$item('Bookstore orders to pay', 'finance.bookstore', 'tag', 'Bookstore orders waiting for payment (walk-ins first)', 'amber', 'finance.bookstore') + ['badge' => self::ordersToPay()]] : []),
                $crud('Fees', 'fee-items', 'tag', 'Tuition and other fees'),
                $crud('Discounts & scholarships', 'discounts', 'percent', 'Discounts and scholarships'),
                $crud('Payment plans', 'payment-plans', 'calendar', 'How tuition is divided into payments'),
            ];
        }

        $comm = [
            $item('Announcements', 'announcements.index', 'megaphone', 'News for parents, students and staff', 'indigo', 'announcements.*') + ['badge' => Announcement::unreadCount($u)],
            $item('Calendar', 'calendar', 'calendar', 'Holidays, exams and events', 'sky'),
        ];
        if ($is(Role::ADMIN, Role::REGISTRAR)) {
            $comm[] = $crud('Add events', 'events', 'calendar-plus', 'Put dates on the school calendar');
        }
        if (! $is(Role::AUDITOR)) {
            $comm[] = $item('Room reservations', 'rooms.bookings', 'calendar', 'Reserve a room for a meeting or event', 'sky', 'rooms.bookings*');
        }
        $g['Communication'] = $comm;

        if ($is(Role::HR, Role::ADMIN)) {
            $g['HR'] = [
                $crud('Employees', 'employees', 'briefcase', 'Staff records', 'slate'),
                ...(School::module('payroll') ? [$item('Payroll', 'payroll.index', 'banknote', 'Salaries and payslips', 'emerald', 'payroll.*')] : []),
            ];
        }

        $more = [];
        if ($is(Role::LIBRARIAN, Role::ADMIN) && School::module('library')) {
            $more[] = $item('Library', 'library.index', 'library', 'Books, borrowing and returns', 'amber', 'library.*');
        }
        if ($is(Role::NURSE, Role::ADMIN) && School::module('clinic')) {
            $more[] = $crud('Clinic', 'clinic-visits', 'heart', 'Clinic visits (private)', 'rose');
        }
        if ($is(Role::GUIDANCE) && School::module('guidance')) {
            $more[] = $crud('Guidance', 'guidance-records', 'compass', 'Counseling notes (confidential)', 'violet');
        }
        if ($is(Role::ADMIN, Role::PRINCIPAL, Role::GUIDANCE, Role::TEACHER)) {
            $more[] = $item('Early warnings', 'early-warning.index', 'alert', 'Students with rising absences, falling scores or missing work', 'rose');
        }
        if ($is(Role::REGISTRAR)) {
            $more[] = $item('Trash', 'trash.index', 'trash', 'Restore or permanently delete removed records');
        }
        if ($is(Role::ADMIN) && School::module('assets')) {
            $more[] = $crud('School property', 'school-assets', 'layers', 'Equipment and furniture, location and custodian');
        }
        if ($is(Role::ADMIN, Role::REGISTRAR) && School::module('alumni')) {
            $more[] = $crud('Alumni', 'alumni', 'users', 'Graduates who agreed to stay in touch');
        }
        if ($more) {
            $g['Clinic & library'] = $more;
        }

        if ($is(Role::ADMIN, Role::REGISTRAR, Role::DEAN) && School::offers('tertiary')) {
            $g['College'] = array_values(array_filter([
                $item('College students', 'college.students', 'users', 'Program, major, minor, enlisted courses and GWA', 'indigo', 'college.students*'),
                $crud('College programs', 'programs', 'cap', 'Degree programs and CMO references'),
                $crud('Majors and minors', 'program-majors', 'layers', 'Specializations per program and minors'),
                $crud('College courses', 'courses', 'book', 'Units, prerequisites and course types'),
                $crud('Curricula', 'curricula', 'calendar', 'Curriculum versions and the curriculum builder'),
                $crud('Elective groups', 'elective-groups', 'layers', 'Elective courses a student picks from'),
                $item('Class offerings', 'college.offerings', 'clock', 'Classes per term, block sections, seats and wait-lists', 'indigo', 'college.offerings*'),
                $is(Role::ADMIN) ? $item('College settings', 'college.settings', 'settings', 'Terms and tuition per unit', 'slate', 'college.settings*') : null,
            ]));
        }

        $g['Help'] = [$item('How it works', 'guide', 'sparkles', 'The school flow step by step, and who does what', 'violet')];

        if ($is(Role::ADMIN)) {
            $g['School setup'] = [
                $item('School settings', 'settings.edit', 'settings', 'Name, logo, grading and rules'),
                ...(School::module('bookstore') ? [$item('Bookstore', 'shop.manage', 'tag', 'Bookstore items and orders', 'amber', 'shop.manage')] : []),
                ...(School::module('online_payments') ? [$item('Payment methods', 'channels.index', 'banknote', 'GCash / bank accounts and QR codes for online payments', 'emerald', 'channels.*')] : []),
                ...(School::module('online_payments') ? [$item('PayMongo', 'paymongo.edit', 'banknote', 'Card, GCash and Maya checkout with automatic receipts', 'emerald', 'paymongo.*')] : []),
                $item('Setup choices', 'school-setup.edit', 'sparkles', 'Internet, country and ID numbers, school type, profile, sign-in, alerts, roles and heads', 'indigo', 'school-setup.*'),
                $item('Modules', 'modules.edit', 'layers', 'Turn optional parts of E-Skwela on or off'),
                $crud('School years', 'school-years', 'calendar', 'Start a new school year'),
                $crud('Grade levels', 'grade-levels', 'cap', 'Kinder to Grade 12'),
                $item('Departments and heads', 'departments.manage', 'layers', 'Learning areas or colleges, and who heads each'),
                $crud('Class schedules', 'session-templates', 'clock', 'School day, periods and breaks per grade'),
                $item('Schedules per grade', 'schedules.edit', 'clock', 'Which schedule each grade follows, and its own breaks'),
                $crud('Learner & staff IDs', 'identifier-types', 'key', 'LRN and other ID numbers, and their rules'),
                $crud('Rooms', 'rooms', 'home', 'Classrooms and how many seats each has'),
                $crud('User accounts', 'users', 'shield', 'Staff logins and roles'),
                $item('Activity log', 'audit', 'history', 'Who changed what, and when'),
                $item('Backups', 'backups.index', 'database', 'Save a copy of all data'),
                $item('Database health', 'db-health.index', 'database', 'Table sizes, missing indexes and archiving old school years'),
                $item('System health', 'system-health.index', 'database', 'Background jobs, backups, disk space and database size'),
                $item('Trash', 'trash.index', 'trash', 'Restore or permanently delete removed records'),
                $item('Data and backups', 'data-settings.edit', 'history', 'How long backups, messages and the activity log are kept'),
                ...(School::module('finance') ? [$item('Finance settings', 'finance-settings.edit', 'wallet', 'Discount policy and payment plan choice')] : []),
            ];
        }

        // Phase 12: bulk import and academic terms
        if ($is(Role::ADMIN, Role::REGISTRAR, Role::HR)) {
            $g['Data import'] = [$item('Bulk import', 'imports.index', 'file', 'Add students, staff, sections or subjects from a spreadsheet', 'slate', 'imports.*')];
        }
        if ($is(Role::ADMIN, Role::REGISTRAR)) {
            $g['Communication'][] = $crud('Terms', 'terms', 'calendar', 'Quarters or semesters of the school year');
        }

        return $g;
    }

    /** The (at most 6) items shown in the sidebar. Everything else is in Ctrl+K and on Home. */
    public static function primary(User $u): array
    {
        $all = collect(self::for($u))->flatten(1)->keyBy('label');
        $pick = match ($u->role) {
            Role::ADMIN => ['Home', 'Students', 'Classes & sections', 'Grades', 'Transactions', 'School settings'],
            Role::REGISTRAR => ['Home', 'Applications', 'Students', 'Classes & sections', 'Document requests', 'Grade approvals'],
            Role::TEACHER => ['Home', 'My classes & grades', 'My classes', 'Class cards', 'Advisory monitor', 'Messages'],
            Role::GUARD => ['Gate scanner', 'Visitors', 'Messages'],
            Role::CASHIER => ['Home', 'Transactions', 'Online payments', 'Students'],
            Role::STUDENT, Role::PARENT => ['Home', 'Grades', 'Attendance', 'Class schedule', 'Payments', 'Messages'],
            default => [],
        };
        $items = collect($pick)->map(fn ($l) => $all->get($l))->filter();
        if ($items->count() < 3) {
            $items = $all->values()->take(6);
        }

        return $items->values()->all();
    }

    /** A menu word in the person's language (lang/<locale>/nav.php); unknown words stay in English. */
    public static function t(string $text): string
    {
        $map = __('nav.labels');

        return is_array($map) && isset($map[$text]) ? $map[$text] : $text;
    }

    /**
     * Translate labels, descriptions and group names for display only. The English label stays in
     * 'key' because hidden/locked features and the start page are stored by it.
     */
    public static function localize(array $groups): array
    {
        $out = [];
        foreach ($groups as $group => $items) {
            $out[$group === '' ? '' : self::t($group)] = self::localizeItems($items);
        }

        return $out;
    }

    public static function localizeItems(array $items): array
    {
        return array_map(fn ($i) => ['key' => $i['label'], 'label' => self::t($i['label']), 'desc' => self::t($i['desc'])] + $i, $items);
    }

    /** Items for the "What would you like to do?" section, grouped by category (Home left out). */
    public static function groupedTiles(User $u): array
    {
        return collect(self::localize(self::for($u)))
            ->map(fn ($items) => array_values(array_filter($items, fn ($i) => $i['icon'] !== 'home' || $i['label'] !== 'Home')))
            ->filter()
            ->mapWithKeys(fn ($items, $group) => [$group ?: 'General' => $items])
            ->all();
    }

    /** All items except Home, for the "What would you like to do?" tiles. */
    public static function tiles(User $u): array
    {
        return collect(self::for($u))->flatten(1)->filter(fn ($i) => $i['icon'] !== 'home')->values()->all();
    }
}
