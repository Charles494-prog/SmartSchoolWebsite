<?php

namespace App\Crud;

use App\Http\Controllers\CollegeController;
use App\Models;
use App\Notifications\GeneralNotice;
use App\Services\StaffAccounts;
use App\Support\Role;
use App\Support\School;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * Simple list/create/edit/delete screens, described as data.
 * Field types: text, number, date, datetime-local, time, email, select, textarea, checkbox, password.
 */
class Resources
{
    public static function get(string $slug): ?array
    {
        return static::all()[$slug] ?? null;
    }

    public static function all(): array
    {
        $levels = fn () => Models\GradeLevel::orderBy('sort_order')->pluck('name', 'id')->all();
        $years = fn () => Models\SchoolYear::orderByDesc('starts_on')->pluck('name', 'id')->all();
        $students = fn () => Models\Student::where('status', 'active')->orderBy('last_name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->full_name.' ('.$s->student_no.')'])->all();

        return [
            'school-years' => [
                'model' => Models\SchoolYear::class, 'title' => 'School years', 'singular' => 'school year',
                'roles' => [Role::ADMIN], 'order' => ['starts_on', 'desc'], 'search' => ['name'],
                'help' => 'Tick "Current" on the school year in progress. Enrollment, fees and reports use the current school year.',
                'columns' => ['name' => 'School year', 'starts_on' => 'Starts', 'ends_on' => 'Ends', 'is_current' => 'Current'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:20', 'placeholder' => '2026-2027'],
                    ['name' => 'enrollment_opens_on', 'label' => 'Registration opens on', 'type' => 'date', 'rules' => 'nullable|date|before_or_equal:starts_on', 'help' => 'When families can start applying. Leave empty to open now.'],
                    ['name' => 'starts_on', 'label' => 'First day of classes', 'type' => 'date', 'rules' => 'required|date'],
                    ['name' => 'ends_on', 'label' => 'Last day of classes', 'type' => 'date', 'rules' => 'required|date|after:starts_on'],
                    ['name' => 'is_current', 'label' => 'This is the current school year', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
                'after_save' => function ($m) {
                    if ($m->is_current) {
                        Models\SchoolYear::where('id', '!=', $m->id)->update(['is_current' => false]);
                    }
                },
            ],
            'terms' => [
                'model' => Models\Term::class, 'title' => 'Terms', 'singular' => 'term',
                'roles' => [Role::ADMIN, Role::REGISTRAR], 'order' => ['starts_on', 'desc'], 'search' => ['name'], 'with' => ['schoolYear'],
                'help' => 'Quarters, semesters or trimesters inside a school year. They show on the school calendar.',
                'columns' => ['schoolYear.name' => 'School year', 'name' => 'Term', 'starts_on' => 'Starts', 'ends_on' => 'Ends'],
                'fields' => [
                    ['name' => 'school_year_id', 'label' => 'School year', 'type' => 'select', 'options' => fn () => Models\SchoolYear::orderByDesc('starts_on')->pluck('name', 'id')->all(), 'rules' => 'required|exists:school_years,id'],
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:60', 'placeholder' => '1st Quarter'],
                    ['name' => 'starts_on', 'label' => 'Starts', 'type' => 'date', 'rules' => 'required|date'],
                    ['name' => 'ends_on', 'label' => 'Ends', 'type' => 'date', 'rules' => 'required|date|after_or_equal:starts_on'],
                ],
            ],
            'rooms' => [
                'model' => Models\Room::class, 'title' => 'Rooms', 'singular' => 'room',
                'roles' => [Role::ADMIN, Role::REGISTRAR], 'order' => ['name', 'asc'], 'search' => ['name', 'building'],
                'help' => 'Each grade level has its own block of rooms: Grade 1 uses Room 101–110, Grade 2 uses 201–210, and so on. Sections pick their home room from their grade\'s block.',
                'panel' => 'crud._rooms-generate', 'with' => ['gradeLevel'],
                'filters' => ['grade_level_id' => ['label' => 'Grade level', 'options' => $levels]],
                'columns' => ['name' => 'Room', 'gradeLevel.name' => 'Grade level', 'building' => 'Building / floor', 'capacity' => 'Seats', 'is_active' => 'In use'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Room name', 'rules' => fn ($m) => ['required', 'max:40', Rule::unique('rooms', 'name')->ignore($m?->id)], 'placeholder' => 'Room 101'],
                    ['name' => 'building', 'label' => 'Building / floor (optional)', 'rules' => 'nullable|max:80', 'placeholder' => 'Main building, 1st floor'],
                    ['name' => 'grade_level_id', 'label' => 'Grade level (whose block this room is in)', 'type' => 'select', 'options' => $levels, 'rules' => 'nullable|exists:grade_levels,id'],
                    ['name' => 'capacity', 'label' => 'Seats (capacity)', 'type' => 'number', 'rules' => 'required|integer|min:1|max:500', 'default' => fn () => 40],
                    ['name' => 'is_active', 'label' => 'In use (untick to hide it from dropdowns)', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'identifier-types' => [
                'model' => Models\IdentifierType::class, 'title' => 'Learner & staff IDs', 'singular' => 'ID type',
                'roles' => [Role::ADMIN], 'order' => ['sort_order', 'asc'], 'search' => ['label', 'key'],
                'panel' => 'crud._country-pack',
                'help' => 'The ID numbers people can have, such as the LRN. Each one has its own rule. Changing a rule never deletes numbers already saved.',
                'columns' => ['label' => 'ID', 'applies_to' => 'For', 'required_at' => 'Needed', 'is_active' => 'On'],
                'fields' => [
                    ['name' => 'label', 'label' => 'Name shown to people', 'rules' => 'required|max:80', 'placeholder' => 'LRN'],
                    ['name' => 'key', 'label' => 'Short code (letters and _ only)', 'rules' => fn ($m) => ['required', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('identifier_types', 'key')->ignore($m?->id)], 'locked' => true],
                    ['name' => 'applies_to', 'label' => 'Who has it', 'type' => 'select', 'options' => fn () => Models\IdentifierType::APPLIES, 'rules' => 'required|in:student,staff,guardian'],
                    ['name' => 'is_required', 'label' => 'Required', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'required_at', 'label' => 'Needed', 'type' => 'select', 'options' => fn () => Models\IdentifierType::REQUIRED_AT, 'rules' => 'required|in:application,enrollment,forms'],
                    ['name' => 'min_length', 'label' => 'Shortest length', 'type' => 'number', 'rules' => 'nullable|integer|min:1|max:64'],
                    ['name' => 'max_length', 'label' => 'Longest length', 'type' => 'number', 'rules' => 'nullable|integer|min:1|max:64|gte:min_length'],
                    ['name' => 'digits_only', 'label' => 'Numbers only', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'pattern', 'label' => 'Pattern (advanced, optional)', 'rules' => ['nullable', 'max:190', fn ($a, $v, $fail) => $v && @preg_match('/^(?:'.$v.')$/u', '') === false ? $fail('This pattern is not valid.') : null], 'help' => 'A regular expression, for example [A-Z]{2}[0-9]{6}.'],
                    ['name' => 'checksum', 'label' => 'Check digit', 'type' => 'select', 'options' => fn () => Models\IdentifierType::CHECKSUMS, 'rules' => 'nullable|in:luhn,mod11'],
                    ['name' => 'unique_scope', 'label' => 'Must be unique', 'type' => 'select', 'options' => fn () => Models\IdentifierType::SCOPES, 'rules' => 'required|in:system,school_year,none'],
                    ['name' => 'show_on_id_card', 'label' => 'Print on ID cards', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'show_on_forms', 'label' => 'Use on forms and documents', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'help', 'label' => 'Hint shown under the field', 'rules' => 'nullable|max:190'],
                    ['name' => 'sort_order', 'label' => 'Order', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:999'],
                    ['name' => 'is_active', 'label' => 'Turned on', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'departments' => [
                'model' => Models\Department::class, 'title' => 'Departments and heads', 'singular' => 'department',
                'roles' => [Role::ADMIN, Role::PRINCIPAL, Role::DEAN], 'order' => ['name', 'asc'], 'search' => ['name'], 'with' => ['head', 'parent'],
                'help' => 'DepEd schools: one per learning area (e.g. Science) with its head teacher. Colleges: colleges, departments and programs with their dean or chair. Link subjects to a department in Subjects; their grades then go to that head before the principal.',
                'columns' => ['name' => 'Department', 'kind' => 'Type', 'parent.name' => 'Part of', 'head.name' => 'Head'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:100', 'placeholder' => 'Science'],
                    ['name' => 'kind', 'label' => 'Type', 'type' => 'select', 'options' => fn () => Models\Department::KINDS, 'rules' => 'required|in:area,college,department,program'],
                    ['name' => 'parent_id', 'label' => 'Part of (optional)', 'type' => 'select', 'options' => fn () => Models\Department::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:departments,id'],
                    ['name' => 'head_id', 'label' => 'Head', 'type' => 'select', 'options' => fn () => Models\User::whereIn('role', [Role::TEACHER, Role::HEAD, Role::PRINCIPAL, Role::DEAN])->where('is_active', true)->orderBy('last_name')->get()->mapWithKeys(fn ($u) => [$u->id => $u->formattedName('last_first').' · '.$u->roleLabel()])->all(), 'rules' => ['nullable', Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('role', [Role::TEACHER, Role::HEAD, Role::PRINCIPAL, Role::DEAN]))], 'help' => 'Can be changed any time. Pending grades follow the new head.'],
                ],
            ],
            'programs' => [
                'model' => Models\Program::class, 'title' => 'College programs', 'singular' => 'program', 'division' => 'tertiary',
                'roles' => [Role::ADMIN, Role::REGISTRAR, Role::DEAN], 'order' => ['code', 'asc'], 'search' => ['code', 'name'], 'with' => ['department'],
                'help' => 'Degree programs such as BSIT, with their CHED memorandum order. Leave the unit rates empty to use the school rates in College settings.',
                'validate' => fn ($d) => array_filter([
                    'max_units' => isset($d['min_units'], $d['max_units']) && $d['min_units'] !== '' && $d['max_units'] !== '' && (float) $d['max_units'] < (float) $d['min_units'] ? __('college.max_below_min') : null,
                    'enlistment_closes_at' => ! empty($d['enlistment_opens_at']) && ! empty($d['enlistment_closes_at']) && strtotime($d['enlistment_closes_at']) <= strtotime($d['enlistment_opens_at']) ? __('college.closes_before_opens') : null,
                ]),
                'columns' => ['code' => 'Code', 'name' => 'Program', 'department.name' => 'College / department', 'cmo_reference' => 'CMO', 'is_active' => 'Offered'],
                'fields' => [
                    ['name' => 'code', 'label' => 'Code', 'rules' => fn ($m) => ['required', 'max:20', Rule::unique('programs', 'code')->ignore($m?->id)], 'placeholder' => 'BSIT'],
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:150', 'placeholder' => 'Bachelor of Science in Information Technology'],
                    ['name' => 'department_id', 'label' => 'College or department', 'type' => 'select', 'options' => fn () => Models\Department::whereIn('kind', ['college', 'department'])->orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:departments,id'],
                    ['name' => 'cmo_reference', 'label' => 'CMO reference (optional)', 'rules' => 'nullable|max:80', 'placeholder' => 'CMO No. 25, s. 2015'],
                    ['name' => 'years', 'label' => 'Years to finish', 'type' => 'number', 'rules' => 'required|integer|min:1|max:6', 'default' => fn () => 4],
                    ['name' => 'lecture_rate', 'label' => 'Tuition per lecture unit (optional)', 'type' => 'number', 'rules' => 'nullable|numeric|min:0|max:100000'],
                    ['name' => 'lab_rate', 'label' => 'Tuition per lab unit (optional)', 'type' => 'number', 'rules' => 'nullable|numeric|min:0|max:100000'],
                    ['name' => 'is_active', 'label' => 'Offered (untick to hide it)', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'enlistment_mode', 'label' => 'How students get their classes', 'type' => 'select', 'options' => fn () => Models\Program::MODES, 'rules' => 'required|in:block,self,mixed', 'default' => fn () => Models\Setting::get('college_enlistment_mode') ?: 'block', 'help' => 'Block: the whole block section at once. Self: students pick each class in the portal. Mixed: either.'],
                    ['name' => 'approval', 'label' => 'Approval of class choices', 'type' => 'select', 'options' => fn () => Models\Program::APPROVALS, 'rules' => 'required|in:none,adviser,dean,both', 'default' => fn () => Models\Setting::get('college_approval') ?: 'none'],
                    ['name' => 'adviser_id', 'label' => 'Program adviser (approves class choices)', 'type' => 'select', 'options' => fn () => Models\User::whereIn('role', [Role::TEACHER, Role::DEAN, Role::REGISTRAR])->orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:users,id'],
                    ['name' => 'min_units', 'label' => 'Minimum units per term (optional)', 'type' => 'number', 'rules' => 'nullable|numeric|min:0|max:60'],
                    ['name' => 'max_units', 'label' => 'Maximum units per term (optional)', 'type' => 'number', 'rules' => 'nullable|numeric|min:0|max:60', 'help' => 'Empty uses the school limit. Staff can still enlist an overload.'],
                    ['name' => 'enlistment_opens_at', 'label' => 'Self-enlistment opens', 'type' => 'datetime-local', 'rules' => 'nullable|date'],
                    ['name' => 'enlistment_closes_at', 'label' => 'Self-enlistment closes', 'type' => 'datetime-local', 'rules' => 'nullable|date'],
                ],
            ],
            'elective-groups' => [
                'model' => Models\ElectiveGroup::class, 'title' => 'Elective groups', 'singular' => 'elective group', 'division' => 'tertiary',
                'roles' => [Role::ADMIN, Role::REGISTRAR, Role::DEAN], 'order' => ['name', 'asc'], 'search' => ['name'], 'with' => ['curriculum.program'],
                'help' => 'Courses a student chooses from, such as "Professional electives – pick 2". The courses must already be in the curriculum.',
                'columns' => ['name' => 'Group', 'curriculum.name' => 'Curriculum', 'pick' => 'Pick', 'course_codes' => 'Courses'],
                'fields' => [
                    ['name' => 'curriculum_id', 'label' => 'Curriculum', 'type' => 'select', 'options' => fn () => Models\Curriculum::with('program')->orderByDesc('effective_year')->get()->mapWithKeys(fn ($c) => [$c->id => $c->label()])->all(), 'rules' => 'required|exists:curricula,id'],
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:100', 'placeholder' => 'Professional electives'],
                    ['name' => 'pick', 'label' => 'How many courses a student takes', 'type' => 'number', 'rules' => 'required|integer|min:1|max:20', 'default' => fn () => 1],
                    ['name' => 'course_codes', 'label' => 'Courses (codes, comma separated)', 'rules' => 'required|max:500', 'placeholder' => 'IT 401, IT 402, IT 403'],
                ],
                'saving' => function ($data, $model) {
                    CollegeController::$pendingElectives = (string) ($data['course_codes'] ?? '');
                    unset($data['course_codes']);

                    return $data;
                },
                'validate' => fn ($data) => CollegeController::electiveErrors($data),
                'after_save' => fn ($m) => CollegeController::syncElectives($m),
            ],
            'program-majors' => [
                'model' => Models\ProgramMajor::class, 'title' => 'Majors and minors', 'singular' => 'major or minor', 'division' => 'tertiary',
                'roles' => [Role::ADMIN, Role::REGISTRAR, Role::DEAN], 'order' => ['name', 'asc'], 'search' => ['code', 'name'], 'with' => ['program'],
                'help' => 'A major belongs to one program. A minor with no program is open to students of every program.',
                'filters' => ['kind' => ['label' => 'Type', 'options' => fn () => Models\ProgramMajor::KINDS]],
                'columns' => ['code' => 'Code', 'name' => 'Name', 'kind' => 'Type', 'program.code' => 'Program'],
                'fields' => [
                    ['name' => 'kind', 'label' => 'Type', 'type' => 'select', 'options' => fn () => Models\ProgramMajor::KINDS, 'rules' => 'required|in:major,minor'],
                    ['name' => 'program_id', 'label' => 'Program (required for a major)', 'type' => 'select', 'options' => fn () => Models\Program::orderBy('code')->pluck('code', 'id')->all(), 'rules' => 'nullable|required_if:kind,major|exists:programs,id'],
                    ['name' => 'code', 'label' => 'Code', 'rules' => 'required|max:20', 'placeholder' => 'WMA'],
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:150', 'placeholder' => 'Web and Mobile Applications'],
                ],
            ],
            'courses' => [
                'model' => Models\Course::class, 'title' => 'College courses', 'singular' => 'course', 'division' => 'tertiary',
                'roles' => [Role::ADMIN, Role::REGISTRAR, Role::DEAN], 'order' => ['code', 'asc'], 'search' => ['code', 'title'], 'with' => ['requisites'],
                'help' => 'Unit-based courses for college (separate from basic-education subjects). Non-credited courses such as NSTP are shown on records but left out of the GWA.',
                'filters' => ['type' => ['label' => 'Type', 'options' => fn () => Models\Course::TYPES]],
                'columns' => ['code' => 'Code', 'title' => 'Title', 'lecture_units' => 'Lec units', 'lab_units' => 'Lab units', 'type' => 'Type', 'credited' => 'In GWA', 'prereq_codes' => 'Prerequisites'],
                'fields' => [
                    ['name' => 'code', 'label' => 'Code', 'rules' => fn ($m) => ['required', 'max:20', Rule::unique('courses', 'code')->ignore($m?->id)], 'placeholder' => 'IT 101'],
                    ['name' => 'title', 'label' => 'Title', 'rules' => 'required|max:150'],
                    ['name' => 'lecture_units', 'label' => 'Lecture units', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:12', 'default' => fn () => 3],
                    ['name' => 'lab_units', 'label' => 'Lab units', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:12', 'default' => fn () => 0],
                    ['name' => 'contact_hours', 'label' => 'Contact hours per week', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:40', 'default' => fn () => 3],
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => fn () => Models\Course::TYPES, 'rules' => 'required|in:core,major,minor,elective,ge'],
                    ['name' => 'credited', 'label' => 'Counts toward the GWA (untick for NSTP, PE if your school excludes them)', 'type' => 'checkbox', 'rules' => 'boolean', 'default' => fn () => true],
                    ['name' => 'prereq_codes', 'label' => 'Prerequisites (course codes, comma separated)', 'rules' => 'nullable|max:300', 'placeholder' => 'IT 101, MATH 1'],
                    ['name' => 'coreq_codes', 'label' => 'Co-requisites (course codes, comma separated)', 'rules' => 'nullable|max:300'],
                ],
                'saving' => function ($data, $model) {
                    CollegeController::$pendingRequisites = ['pre' => $data['prereq_codes'] ?? '', 'co' => $data['coreq_codes'] ?? ''];
                    unset($data['prereq_codes'], $data['coreq_codes']);

                    return $data;
                },
                'validate' => fn ($data) => CollegeController::requisiteErrors($data),
                'after_save' => fn ($m) => CollegeController::syncRequisites($m),
            ],
            'curricula' => [
                'model' => Models\Curriculum::class, 'title' => 'Curricula', 'singular' => 'curriculum', 'division' => 'tertiary',
                'roles' => [Role::ADMIN, Role::REGISTRAR, Role::DEAN], 'order' => ['effective_year', 'desc'], 'search' => ['name'], 'with' => ['program'],
                'help' => 'One version per program and effectivity year. Open "Curriculum builder" to place courses in each year and term.',
                'panel' => 'college._curricula-panel',
                'columns' => ['program.code' => 'Program', 'name' => 'Curriculum', 'effective_year' => 'Effective', 'is_active' => 'In use'],
                'fields' => [
                    ['name' => 'program_id', 'label' => 'Program', 'type' => 'select', 'options' => fn () => Models\Program::orderBy('code')->pluck('code', 'id')->all(), 'rules' => 'required|exists:programs,id'],
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:100', 'placeholder' => 'BSIT Curriculum'],
                    ['name' => 'effective_year', 'label' => 'Effective from (school year starting)', 'type' => 'number', 'rules' => fn ($m) => ['required', 'integer', 'min:1990', 'max:2100', Rule::unique('curricula', 'effective_year')->where('program_id', request('program_id'))->ignore($m?->id)], 'default' => fn () => (int) date('Y')],
                    ['name' => 'is_active', 'label' => 'In use', 'type' => 'checkbox', 'rules' => 'boolean', 'default' => fn () => true],
                ],
            ],
            'session-templates' => [
                'model' => Models\SessionTemplate::class, 'title' => 'Class schedules', 'singular' => 'class schedule',
                'roles' => [Role::ADMIN], 'order' => ['name', 'asc'], 'search' => ['name'],
                'help' => 'When the school day starts and ends, how long a period is, and the breaks. Give each grade level a schedule in Grade levels (for example Grades 1, 3, 5 in the morning). The timetable never puts a class over a break.',
                'columns' => ['name' => 'Schedule', 'day_start' => 'Starts', 'day_end' => 'Dismissal', 'period_minutes' => 'Period (min)', 'breaks_text' => 'Breaks'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:60', 'placeholder' => 'Morning'],
                    ['name' => 'day_start', 'label' => 'Classes start', 'type' => 'time', 'rules' => 'required|date_format:H:i'],
                    ['name' => 'day_end', 'label' => 'Dismissal', 'type' => 'time', 'rules' => 'required|date_format:H:i|after:day_start'],
                    ['name' => 'period_minutes', 'label' => 'Period length (minutes)', 'type' => 'number', 'rules' => 'required|integer|min:15|max:240', 'default' => fn () => 60],
                    ['name' => 'breaks_text', 'label' => 'Breaks', 'rules' => ['nullable', 'max:300'], 'placeholder' => 'Recess 10:00-10:20; Lunch 12:00-13:00', 'help' => 'Name and time of each break, separated by semicolons. Colleges can leave this empty: gaps between classes are breaks.'],
                    ['name' => 'is_default', 'label' => 'Use for grade levels without a schedule', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'grade-levels' => [
                'model' => Models\GradeLevel::class, 'title' => 'Grade levels', 'singular' => 'grade level',
                'roles' => [Role::ADMIN], 'order' => ['sort_order', 'asc'], 'search' => ['name'], 'with' => ['next'],
                'help' => '"Promotes to" decides where students go after passing. Leave it empty for the last level (they graduate).',
                'columns' => ['sort_order' => '#', 'name' => 'Grade level', 'department' => 'Department', 'terms' => 'Grading periods', 'next.name' => 'Promotes to'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:40', 'placeholder' => 'Grade 7'],
                    ['name' => 'department', 'label' => 'Department', 'type' => 'select', 'options' => fn () => Models\GradeLevel::DEPARTMENTS, 'rules' => 'required'],
                    ['name' => 'sort_order', 'label' => 'Order', 'type' => 'number', 'rules' => 'required|integer|min:0'],
                    ['name' => 'terms', 'label' => 'Grading periods per year', 'type' => 'number', 'rules' => 'required|integer|min:1|max:6', 'help' => 'How many grading periods (e.g. 4 quarters).'],
                    ['name' => 'numeric_grades', 'label' => 'Uses numeric grades (untick for Kindergarten)', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'session_template_id', 'label' => 'Class schedule', 'type' => 'select', 'options' => fn () => Models\SessionTemplate::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:session_templates,id', 'help' => 'Morning, afternoon or whole day. Set them up under School setup → Class schedules.'],
                    ['name' => 'break_overrides_text', 'label' => 'Different break times for this grade (optional)', 'rules' => ['nullable', 'max:300', 'regex:/^[^;]*\d{1,2}:\d{2}\s*[-–]\s*\d{1,2}:\d{2}(;[^;]*\d{1,2}:\d{2}\s*[-–]\s*\d{1,2}:\d{2})*;?\s*$/u'], 'placeholder' => 'Recess 10:00-10:20; Lunch 12:00-13:00', 'help' => 'Leave empty to use the class schedule\'s breaks.'],
                    ['name' => 'next_grade_level_id', 'label' => 'Promotes to', 'type' => 'select', 'options' => $levels, 'rules' => 'nullable|exists:grade_levels,id'],
                ],
            ],
            'subjects' => [
                'model' => Models\Subject::class, 'icon' => 'book', 'empty' => 'Subjects are made once per grade level, then added to sections.', 'steps' => ['Click <b>Add subject</b>.', 'Type a code (e.g. MATH7) and the name, and choose the grade level.', 'Set the weights for quizzes, projects, exams and attendance – the total must be 100.', 'Save, then add it to sections in <b>Classes &amp; sections</b> → a section → <b>Subjects &amp; teachers</b>.'], 'title' => 'Subjects', 'singular' => 'subject',
                'roles' => [Role::ADMIN, Role::REGISTRAR], 'order' => ['name', 'asc'], 'search' => ['code', 'name'], 'with' => ['gradeLevel'],
                'help' => 'Weights decide how much quizzes, projects, exams and attendance count toward the grade. They must add up to 100 (for example 30 / 50 / 20 / 0). Teachers can ask for different weights for their own class; you approve them in Grades.',
                'filters' => ['grade_level_id' => ['label' => 'Grade level', 'options' => $levels]],
                'columns' => ['name' => 'Subject', 'gradeLevel.name' => 'Grade level', 'ww_weight' => 'Quizzes %', 'pt_weight' => 'Projects %', 'qa_weight' => 'Exams %', 'at_weight' => 'Attendance %'],
                'fields' => [
                    ['name' => 'hours_per_week', 'label' => 'Hours per week (blank = DepEd default for the grade)', 'type' => 'number', 'rules' => 'nullable|integer|min:1|max:10', 'help' => 'How many 1-hour classes a week. The timetable spreads them over different days.'],
                    ['group' => 'Subject', 'name' => 'code', 'label' => 'Code', 'rules' => 'required|max:30', 'placeholder' => 'MATH7'],
                    ['group' => 'Subject', 'name' => 'name', 'label' => 'Subject name', 'rules' => 'required|max:120'],
                    ['group' => 'Subject', 'name' => 'department_id', 'label' => 'Department (whose head approves its grades first)', 'type' => 'select', 'options' => fn () => Models\Department::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:departments,id'],
                    ['group' => 'Subject', 'name' => 'grade_level_id', 'label' => 'Grade level', 'type' => 'select', 'options' => $levels, 'rules' => 'nullable|exists:grade_levels,id'],
                    ['group' => 'Subject', 'name' => 'semester', 'label' => 'Semester (SHS only)', 'type' => 'select', 'options' => fn () => [1 => '1st semester', 2 => '2nd semester'], 'rules' => 'nullable|in:1,2'],
                    ['group' => 'Subject', 'name' => 'is_active', 'label' => 'Active', 'help' => 'Inactive subjects are hidden when making class schedules.', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['group' => 'How the grade is computed', 'name' => 'ww_weight', 'label' => 'Quizzes & seatwork %', 'type' => 'number', 'rules' => 'required|integer|min:0|max:100'],
                    ['group' => 'How the grade is computed', 'name' => 'pt_weight', 'label' => 'Projects & performance %', 'type' => 'number', 'rules' => 'required|integer|min:0|max:100'],
                    ['group' => 'How the grade is computed', 'name' => 'qa_weight', 'label' => 'Exams / summative %', 'type' => 'number', 'rules' => 'required|integer|min:0|max:100'],
                    ['group' => 'How the grade is computed', 'name' => 'at_weight', 'label' => 'Attendance %', 'type' => 'number', 'rules' => 'required|integer|min:0|max:100', 'default' => fn () => 0],
                ],
                'sum' => ['fields' => ['ww_weight', 'pt_weight', 'qa_weight', 'at_weight'], 'total' => 100, 'label' => 'Total of all weights'],
                'validate' => function (array $d) {
                    return ((int) $d['ww_weight'] + (int) $d['pt_weight'] + (int) $d['qa_weight'] + (int) ($d['at_weight'] ?? 0)) === 100 ? [] : ['ww_weight' => 'The weights must add up to 100.'];
                },
            ],
            'users' => [
                'model' => Models\User::class, 'title' => 'User accounts', 'singular' => 'user',
                'roles' => [Role::ADMIN], 'order' => ['last_name', 'asc'], 'search' => ['name', 'first_name', 'last_name', 'email'],
                'help' => 'Parent and student accounts are created automatically from the student profile or an approved application. A new password forces the user to change it at next login.',
                'filters' => ['role' => ['label' => 'Role', 'options' => fn () => Role::LABELS]],
                'columns' => ['name' => 'Name', 'email' => 'Email', 'role' => 'Role', 'is_active' => 'Active', 'last_login_at' => 'Last login'],
                'fields' => [
                    ['name' => 'first_name', 'label' => 'First name', 'rules' => 'required|max:80'],
                    ['name' => 'middle_name', 'label' => 'Middle name', 'rules' => 'nullable|max:80', 'help' => 'Leave empty if they have none.'],
                    ['name' => 'last_name', 'label' => 'Last name', 'rules' => 'required|max:80'],
                    ['name' => 'suffix', 'label' => 'Suffix', 'rules' => 'nullable|max:10', 'help' => 'Jr., Sr., III'],
                    ['name' => 'email', 'label' => 'Email (used to log in)', 'type' => 'email', 'rules' => fn ($m) => ['required', 'email', Rule::unique('users', 'email')->ignore($m?->id)]],
                    ['name' => 'phone', 'label' => 'Mobile no.', 'rules' => 'nullable|max:30'],
                    ['name' => 'role', 'label' => 'Role', 'type' => 'select', 'options' => fn () => Role::LABELS, 'rules' => ['required', Rule::in(array_keys(Role::LABELS))]],
                    ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'rules' => fn ($m) => $m ? 'nullable|min:8' : 'required|min:8', 'help' => 'Leave empty to keep the current password.'],
                    ['name' => 'is_active', 'label' => 'Account active (untick to block login)', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
                'saving' => function (array $d, $m) {
                    if (empty($d['password'])) {
                        unset($d['password']);
                    } else {
                        $d['must_change_password'] = $m?->id !== auth()->id();
                    }

                    return $d;
                },
                'can_delete' => fn ($m) => $m->id !== auth()->id(),
            ],
            'fee-items' => [
                'module' => 'finance',
                'model' => Models\FeeItem::class, 'title' => 'Fees', 'singular' => 'fee',
                'roles' => [Role::ADMIN, Role::CASHIER], 'order' => ['name', 'asc'], 'search' => ['name'], 'with' => ['gradeLevel', 'schoolYear'],
                'help' => 'Fees are added to each student\'s statement of account for the school year. Leave Grade level empty to charge every level.',
                'filters' => ['school_year_id' => ['label' => 'School year', 'options' => $years], 'grade_level_id' => ['label' => 'Grade level', 'options' => $levels]],
                'columns' => ['schoolYear.name' => 'School year', 'gradeLevel.name' => 'Grade level', 'name' => 'Fee', 'category' => 'Category', 'amount' => 'Amount'],
                'fields' => [
                    ['name' => 'school_year_id', 'label' => 'School year', 'type' => 'select', 'options' => $years, 'rules' => 'required|exists:school_years,id', 'default' => fn () => Models\SchoolYear::current()?->id],
                    ['name' => 'grade_level_id', 'label' => 'Grade level (empty = all levels)', 'type' => 'select', 'options' => $levels, 'rules' => 'nullable|exists:grade_levels,id'],
                    ['name' => 'name', 'label' => 'Fee name', 'rules' => 'required|max:120', 'placeholder' => 'Tuition fee'],
                    ['name' => 'category', 'label' => 'Category', 'type' => 'select', 'options' => fn () => ['tuition' => 'Tuition', 'miscellaneous' => 'Miscellaneous', 'other' => 'Other'], 'rules' => 'required'],
                    ['name' => 'amount', 'label' => 'Amount (₱)', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                ],
            ],
            'payment-plans' => [
                'module' => 'finance',
                'model' => Models\PaymentPlan::class, 'title' => 'Payment plans', 'singular' => 'payment plan',
                'roles' => [Role::ADMIN, Role::CASHIER], 'order' => ['installments', 'asc'], 'search' => ['name'],
                'help' => 'How the total is divided. Example: 10 payments, 1 month apart, 20% down payment = 20% at enrollment, the rest in 9 equal monthly payments. A surcharge adds a % for paying in installments. You can still change any single student\'s schedule by hand on their account.',
                'columns' => ['name' => 'Plan', 'installments' => 'Payments', 'months_between' => 'Months apart', 'downpayment_percent' => 'Down payment %', 'surcharge_percent' => 'Surcharge %', 'is_active' => 'Offered'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Plan name', 'rules' => 'required|max:60', 'placeholder' => 'Monthly (10 payments)'],
                    ['name' => 'installments', 'label' => 'Number of payments', 'type' => 'number', 'rules' => 'required|integer|min:1|max:24', 'default' => fn () => 1],
                    ['name' => 'months_between', 'label' => 'Months between payments', 'type' => 'number', 'rules' => 'required|integer|min:1|max:12', 'default' => fn () => 1],
                    ['name' => 'downpayment_percent', 'label' => 'Down payment (% of total, 0 = equal parts)', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0|max:100', 'default' => fn () => 0],
                    ['name' => 'surcharge_percent', 'label' => 'Installment surcharge %', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0|max:50', 'default' => fn () => 0],
                    ['name' => 'is_active', 'label' => 'Offer this plan', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'discounts' => [
                'module' => 'finance',
                'model' => Models\Discount::class, 'title' => 'Discounts & scholarships', 'singular' => 'discount',
                'roles' => [Role::ADMIN, Role::CASHIER], 'order' => ['name', 'asc'], 'search' => ['name'],
                'columns' => ['name' => 'Name', 'type' => 'Type', 'value' => 'Value', 'tuition_only' => 'Tuition only', 'is_scholarship' => 'Scholarship'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:120', 'placeholder' => 'Sibling discount'],
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => fn () => ['percent' => 'Percent (%)', 'fixed' => 'Fixed amount (₱)'], 'rules' => 'required|in:percent,fixed'],
                    ['name' => 'value', 'label' => 'Value', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    ['name' => 'tuition_only', 'label' => 'Apply to tuition only (not miscellaneous fees)', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'is_scholarship', 'label' => 'This is a scholarship', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'scholarships' => [
                'model' => Models\Scholarship::class, 'title' => 'Scholarship programs', 'singular' => 'scholarship',
                'roles' => [Role::ADMIN, Role::REGISTRAR], 'order' => ['name', 'asc'], 'search' => ['name', 'sponsor'],
                'help' => 'Scholarships families can apply for from their portal. Applications are reviewed in Scholarships. Link a discount so Finance knows what to apply once approved.',
                'columns' => ['name' => 'Name', 'sponsor' => 'Sponsor', 'slots' => 'Slots', 'opens_on' => 'Opens', 'closes_on' => 'Closes', 'is_active' => 'Open'],
                'fields' => [
                    ['name' => 'name', 'label' => 'Name', 'rules' => 'required|max:120', 'placeholder' => 'Academic excellence scholarship'],
                    ['name' => 'sponsor', 'label' => 'Sponsor (optional)', 'rules' => 'nullable|max:120', 'placeholder' => 'Alumni association'],
                    ['name' => 'description', 'label' => 'What it gives', 'type' => 'textarea', 'rules' => 'nullable|max:2000'],
                    ['name' => 'requirements', 'label' => 'What to prepare', 'type' => 'textarea', 'rules' => 'nullable|max:2000'],
                    ['name' => 'discount_id', 'label' => 'Discount Finance applies (optional)', 'type' => 'select', 'options' => fn () => Models\Discount::orderBy('name')->pluck('name', 'id')->all(), 'rules' => 'nullable|exists:discounts,id'],
                    ['name' => 'slots', 'label' => 'Slots (empty = no limit)', 'type' => 'number', 'rules' => 'nullable|integer|min:1|max:10000'],
                    ['name' => 'opens_on', 'label' => 'Applications open (optional)', 'type' => 'date', 'rules' => 'nullable|date'],
                    ['name' => 'closes_on', 'label' => 'Applications close (optional)', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:opens_on'],
                    ['name' => 'is_active', 'label' => 'Accepting applications', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
            ],
            'events' => [
                'model' => Models\Event::class, 'title' => 'Calendar events', 'singular' => 'event',
                'roles' => [Role::ADMIN, Role::REGISTRAR], 'order' => ['starts_on', 'desc'], 'search' => ['title'],
                'columns' => ['starts_on' => 'Date', 'ends_on' => 'Until', 'title' => 'Title', 'type' => 'Type'],
                'fields' => [
                    ['name' => 'title', 'label' => 'Title', 'rules' => 'required|max:150'],
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => fn () => Models\Event::TYPES, 'rules' => 'required'],
                    ['name' => 'starts_on', 'label' => 'Date', 'type' => 'date', 'rules' => 'required|date'],
                    ['name' => 'ends_on', 'label' => 'Until (optional)', 'type' => 'date', 'rules' => 'nullable|date|after_or_equal:starts_on'],
                    ['name' => 'starts_at', 'label' => 'Starts at (leave empty for all day)', 'type' => 'time', 'rules' => 'nullable|date_format:H:i'],
                    ['name' => 'ends_at', 'label' => 'Ends at', 'type' => 'time', 'rules' => 'nullable|date_format:H:i|after:starts_at'],
                    ['name' => 'no_class', 'label' => 'No classes on these days (attendance and timetable skip them; holidays always do)', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'description', 'label' => 'Details', 'type' => 'textarea', 'rules' => 'nullable|max:2000'],
                ],
            ],
            'transfers' => [
                'model' => Models\Transfer::class, 'title' => 'Transfer records', 'singular' => 'transfer record',
                'roles' => [Role::ADMIN, Role::REGISTRAR], 'order' => ['transfer_date', 'desc'], 'search' => ['school_name'], 'with' => ['student'],
                'help' => 'Each transfer is its own record (history). You can fix the school name, date or reason, but not the student or the direction – if a student moves again, add a new transfer record.',
                'columns' => ['transfer_date' => 'Date', 'student.full_name' => 'Student', 'direction' => 'In/Out', 'school_name' => 'School', 'reason' => 'Reason'],
                'fields' => [
                    ['name' => 'student_id', 'label' => 'Student', 'type' => 'select', 'options' => fn () => Models\Student::orderBy('last_name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->full_name])->all(), 'rules' => 'required|exists:students,id', 'locked' => true],
                    ['name' => 'direction', 'label' => 'Direction', 'type' => 'select', 'options' => fn () => ['in' => 'Transferred in', 'out' => 'Transferred out'], 'rules' => 'required|in:in,out', 'locked' => true],
                    ['name' => 'school_name', 'label' => 'Other school', 'rules' => 'required|max:200'],
                    ['name' => 'transfer_date', 'label' => 'Date', 'type' => 'date', 'rules' => 'required|date'],
                    ['name' => 'reason', 'label' => 'Reason', 'type' => 'textarea', 'rules' => 'nullable|max:1000'],
                ],
            ],
            'school-assets' => [
                'module' => 'assets',
                'model' => Models\SchoolAsset::class, 'title' => 'School property', 'singular' => 'item',
                'roles' => [Role::ADMIN], 'order' => ['tag', 'asc'], 'search' => ['tag', 'name', 'location'], 'with' => ['custodian'],
                'help' => 'Equipment, furniture and devices the school owns, where they are and who is responsible for them.',
                'filters' => [
                    'condition' => ['label' => 'Condition', 'options' => fn () => Models\SchoolAsset::CONDITIONS],
                    'category' => ['label' => 'Category', 'options' => fn () => Models\SchoolAsset::query()->distinct()->orderBy('category')->pluck('category', 'category')->all()],
                ],
                'columns' => ['tag' => 'Property no.', 'name' => 'Item', 'category' => 'Category', 'location' => 'Location', 'custodian_name' => 'Custodian', 'condition_label' => 'Condition'],
                'fields' => [
                    ['name' => 'tag', 'label' => 'Property number', 'rules' => fn ($m) => ['required', 'max:40', Rule::unique('school_assets', 'tag')->ignore($m?->id)], 'placeholder' => 'ICT-2026-001'],
                    ['name' => 'name', 'label' => 'Item', 'rules' => 'required|max:150', 'placeholder' => 'Laptop, Acer Aspire 5'],
                    ['name' => 'category', 'label' => 'Category', 'rules' => 'required|max:60', 'placeholder' => 'ICT equipment'],
                    ['name' => 'location', 'label' => 'Location', 'rules' => 'nullable|max:120', 'placeholder' => 'Computer lab'],
                    ['name' => 'custodian_id', 'label' => 'Custodian (responsible staff)', 'type' => 'select', 'options' => fn () => Models\Employee::where('status', '!=', 'resigned')->orderBy('last_name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->full_name])->all(), 'rules' => 'nullable|exists:employees,id'],
                    ['name' => 'condition', 'label' => 'Condition', 'type' => 'select', 'options' => fn () => Models\SchoolAsset::CONDITIONS, 'rules' => ['required', Rule::in(array_keys(Models\SchoolAsset::CONDITIONS))], 'default' => fn () => 'good'],
                    ['name' => 'acquired_on', 'label' => 'Date acquired', 'type' => 'date', 'rules' => 'nullable|date|before_or_equal:today'],
                    ['name' => 'cost', 'label' => 'Cost (PHP)', 'type' => 'number', 'rules' => 'nullable|numeric|min:0|max:9999999999'],
                    ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'rules' => 'nullable|max:2000'],
                ],
            ],
            'alumni' => [
                'module' => 'alumni',
                'model' => Models\Alumnus::class, 'title' => 'Alumni', 'singular' => 'alumnus',
                'roles' => [Role::ADMIN, Role::REGISTRAR], 'order' => ['batch_year', 'desc'], 'search' => ['first_name', 'last_name', 'occupation'],
                'help' => 'Graduates who agreed to stay in touch. Save contact details only when the graduate gave consent (Data Privacy Act).',
                'filters' => ['batch_year' => ['label' => 'Batch', 'options' => fn () => Models\Alumnus::query()->distinct()->orderByDesc('batch_year')->pluck('batch_year', 'batch_year')->all()]],
                'columns' => ['full_name' => 'Name', 'batch_year' => 'Batch', 'occupation' => 'Work / studies', 'consent_given' => 'Consent'],
                'fields' => [
                    ['name' => 'student_id', 'label' => 'Former student record (optional)', 'type' => 'select', 'options' => fn () => Models\Student::where('status', 'graduated')->orderBy('last_name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->full_name])->all(), 'rules' => fn ($m) => ['nullable', 'exists:students,id', Rule::unique('alumni', 'student_id')->ignore($m?->id)]],
                    ['name' => 'first_name', 'label' => 'First name', 'rules' => 'required|max:80'],
                    ['name' => 'last_name', 'label' => 'Last name', 'rules' => 'required|max:80'],
                    ['name' => 'batch_year', 'label' => 'Batch (year graduated)', 'type' => 'number', 'rules' => 'required|integer|min:1900|max:'.(now()->year + 1)],
                    ['name' => 'occupation', 'label' => 'Work or further studies', 'rules' => 'nullable|max:150'],
                    ['name' => 'consent_given', 'label' => 'The graduate agreed to be contacted by the school', 'type' => 'checkbox', 'rules' => 'boolean'],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:150|required_if_accepted:consent_given', 'help' => 'Only with consent.'],
                    ['name' => 'phone', 'label' => 'Phone', 'rules' => 'nullable|max:30'],
                ],
                'saving' => function (array $d, $m) {
                    // No consent, no contact details.
                    if (empty($d['consent_given'])) {
                        $d['email'] = null;
                        $d['phone'] = null;
                    }

                    return $d;
                },
            ],
            'clinic-visits' => [
                'module' => 'clinic',
                'model' => Models\ClinicVisit::class, 'title' => 'Clinic visits', 'singular' => 'clinic visit',
                'roles' => [Role::ADMIN, Role::NURSE], 'order' => ['visited_at', 'desc'], 'search' => ['complaint'], 'with' => ['student', 'employee'],
                'help' => 'Students and staff. Health information is sensitive personal information under the Data Privacy Act. Only the nurse and administrator can see these records.',
                'columns' => ['visited_at' => 'When', 'patient_name' => 'Patient', 'complaint' => 'Complaint', 'treatment' => 'Treatment', 'sent_home' => 'Sent home'],
                'fields' => array_values(array_filter([
                    ['name' => 'student_id', 'label' => 'Student', 'type' => 'select', 'options' => $students, 'help' => 'Pick a student or a staff member.', 'rules' => 'nullable|required_without:employee_id|prohibits:employee_id|exists:students,id'],
                    ['name' => 'employee_id', 'label' => 'Staff member', 'type' => 'select', 'options' => fn () => Models\Employee::where('status', '!=', 'resigned')->orderBy('last_name')->get()->mapWithKeys(fn ($e) => [$e->id => $e->full_name.' – '.$e->position])->all(), 'rules' => 'nullable|required_without:student_id|exists:employees,id'],
                    ['name' => 'visited_at', 'label' => 'Date & time', 'type' => 'datetime-local', 'rules' => 'required|date', 'default' => fn () => now()->format('Y-m-d\TH:i')],
                    ['name' => 'complaint', 'label' => 'Complaint', 'rules' => 'required|max:200'],
                    ['name' => 'assessment', 'label' => 'Assessment', 'type' => 'textarea', 'rules' => 'nullable|max:2000'],
                    ['name' => 'treatment', 'label' => 'Treatment / action', 'type' => 'textarea', 'rules' => 'nullable|max:2000'],
                    ['name' => 'sent_home', 'label' => 'Sent home', 'type' => 'checkbox', 'rules' => 'boolean'],
                    // Parents have no portal accounts or email on the school-network-only (LAN) setup.
                    School::allows('parent_accounts') ? ['name' => 'parent_notified', 'label' => 'Notify parent/guardian now (portal + email) – students only', 'type' => 'checkbox', 'rules' => 'boolean'] : null,
                ])),
                'saving' => function (array $d, $m) {
                    $d['recorded_by'] ??= auth()->id();
                    if (! empty($d['employee_id']) || ! School::allows('parent_accounts')) {
                        $d['parent_notified'] = false;
                    }

                    return $d;
                },
                'after_save' => function ($m) {
                    if (! $m->student || ! School::allows('parent_accounts')) {
                        return;
                    }
                    if ($m->parent_notified && $m->wasChanged('parent_notified') || ($m->wasRecentlyCreated && $m->parent_notified)) {
                        $users = $m->student->guardians()->whereNotNull('user_id')->with('user')->get()->pluck('user')->filter();
                        Notification::send($users, new GeneralNotice(
                            'Clinic visit', "{$m->student->first_name} visited the school clinic ({$m->complaint})".($m->sent_home ? ' and was sent home' : '').'. Please contact the school nurse for details.', '/portal', true));
                    }
                },
            ],
            'guidance-records' => [
                'module' => 'guidance',
                'model' => Models\GuidanceRecord::class, 'title' => 'Guidance records', 'singular' => 'guidance record',
                'roles' => [Role::GUIDANCE], 'order' => ['recorded_on', 'desc'], 'search' => ['title'], 'with' => ['student'],
                'help' => 'Confidential. Only guidance counselors can open these records (not even administrators).',
                'columns' => ['recorded_on' => 'Date', 'student.full_name' => 'Student', 'type' => 'Type', 'title' => 'Title'],
                'fields' => [
                    ['name' => 'student_id', 'label' => 'Student', 'type' => 'select', 'options' => $students, 'rules' => 'required|exists:students,id'],
                    ['name' => 'recorded_on', 'label' => 'Date', 'type' => 'date', 'rules' => 'required|date', 'default' => fn () => now()->toDateString()],
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => fn () => Models\GuidanceRecord::TYPES, 'rules' => 'required'],
                    ['name' => 'title', 'label' => 'Title', 'rules' => 'required|max:200'],
                    ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'rules' => 'required|max:10000'],
                    ['name' => 'is_confidential', 'label' => 'Confidential', 'type' => 'checkbox', 'rules' => 'boolean'],
                ],
                'saving' => function (array $d, $m) {
                    $d['counselor_id'] ??= auth()->id();

                    return $d;
                },
            ],
            'employees' => [
                'saving' => function (array $d, $m) {
                    unset($d['login_email'], $d['login_role']);
                    if (blank($d['employee_no'] ?? null)) {
                        $d['employee_no'] = $m?->employee_no ?: Models\Employee::nextNumber();
                    }

                    return $d;
                },
                'after_save' => fn ($m) => StaffAccounts::sync($m, request('login_email'), request('login_role')),
                'model' => Models\Employee::class, 'icon' => 'briefcase', 'empty' => 'Add teachers and staff here. Give them a login if they will use E-Skwela.', 'steps' => ['Click <b>Add employee</b>.', 'Fill in the name, position and monthly salary. Leave the employee number empty to number it automatically.', 'To give a login, type their email under <b>E-Skwela login</b> and choose what they can open (e.g. Teacher).', 'Save and write down the temporary password shown.'], 'title' => 'Employees', 'singular' => 'employee',
                'roles' => [Role::ADMIN, Role::HR], 'order' => ['last_name', 'asc'], 'search' => ['first_name', 'last_name', 'employee_no', 'position'],
                'columns' => ['employee_no' => 'Emp. no.', 'full_name' => 'Name', 'position' => 'Position', 'department' => 'Department', 'employment_type' => 'Type', 'monthly_salary' => 'Monthly salary', 'status' => 'Status'],
                'fields' => [
                    ['group' => 'Person', 'name' => 'employee_no', 'label' => 'Employee no.', 'placeholder' => 'Automatic', 'help' => 'Leave empty to number automatically (e.g. EMP-2026-0001).', 'rules' => fn ($m) => ['nullable', 'max:30', Rule::unique('employees', 'employee_no')->ignore($m?->id)]],
                    ['group' => 'Person', 'name' => 'first_name', 'label' => 'First name', 'rules' => 'required|max:80'],
                    ['group' => 'Person', 'name' => 'middle_name', 'label' => 'Middle name', 'rules' => 'nullable|max:80'],
                    ['group' => 'Person', 'name' => 'last_name', 'label' => 'Last name', 'rules' => 'required|max:80'],
                    ['group' => 'Person', 'name' => 'suffix', 'label' => 'Suffix', 'rules' => 'nullable|max:10', 'help' => 'Jr., Sr., III'],
                    ['group' => 'Job & pay', 'name' => 'position', 'label' => 'Position', 'rules' => 'required|max:100', 'placeholder' => 'Teacher I'],
                    ['group' => 'Job & pay', 'name' => 'department', 'label' => 'Department', 'rules' => 'nullable|max:100'],
                    ['group' => 'Job & pay', 'name' => 'employment_type', 'label' => 'Employment type', 'type' => 'select', 'options' => fn () => Models\Employee::TYPES, 'rules' => 'required'],
                    ['group' => 'Job & pay', 'name' => 'date_hired', 'label' => 'Date hired', 'type' => 'date', 'rules' => 'nullable|date'],
                    ['group' => 'Job & pay', 'name' => 'monthly_salary', 'label' => 'Monthly salary (₱)', 'type' => 'number', 'step' => '0.01', 'rules' => 'required|numeric|min:0'],
                    ['group' => 'Government numbers', 'name' => 'tin', 'label' => 'TIN', 'rules' => 'nullable|max:20'],
                    ['group' => 'Government numbers', 'name' => 'sss_no', 'label' => 'SSS no.', 'rules' => 'nullable|max:20'],
                    ['group' => 'Government numbers', 'name' => 'philhealth_no', 'label' => 'PhilHealth no.', 'rules' => 'nullable|max:20'],
                    ['group' => 'Government numbers', 'name' => 'pagibig_no', 'label' => 'Pag-IBIG no.', 'rules' => 'nullable|max:20'],
                    ['group' => 'E-Skwela login', 'name' => 'login_email', 'label' => 'Login email', 'type' => 'email', 'help' => 'Leave empty if this person does not use E-Skwela. A temporary password is created and shown once; they must change it at first login.',
                        'rules' => fn ($m) => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($m?->user_id)], 'placeholder' => 'name@school.edu.ph'],
                    ['group' => 'E-Skwela login', 'name' => 'login_role', 'label' => 'What can they open?', 'type' => 'select', 'options' => fn () => Role::staffChoices(auth()->user()), 'rules' => fn () => ['nullable', 'required_with:login_email', Rule::in(array_keys(Role::staffChoices(auth()->user())))]],
                    ['group' => 'Job & pay', 'name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => fn () => ['active' => 'Active', 'on_leave' => 'On leave', 'resigned' => 'Resigned'], 'rules' => 'required'],
                ],
            ],
        ];
    }
}
