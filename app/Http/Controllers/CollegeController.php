<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\ElectiveGroup;
use App\Models\Enlistment;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ProgramMajor;
use App\Models\Setting;
use App\Services\Billing;
use App\Services\CollegeEnlistment;
use App\Services\Tertiary;
use App\Support\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tertiary division: college settings, curriculum builder and per-student program/enlistment/grades. */
class CollegeController extends Controller
{
    /** Requisite codes typed on the course form, kept between CRUD "saving" and "after_save". */
    public static array $pendingRequisites = [];

    private static function codes(string $s): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($c) => trim($c), explode(',', $s)), fn ($c) => $c !== '')));
    }

    /** CRUD validate hook: every typed code must be an existing course. */
    public static function requisiteErrors(array $data): array
    {
        $errs = [];
        foreach (['prereq_codes' => 'pre', 'coreq_codes' => 'co'] as $f => $label) {
            $codes = self::codes((string) ($data[$f] ?? ''));
            $missing = array_diff(array_map('strtoupper', $codes), Course::whereIn('code', $codes)->pluck('code')->map(fn ($c) => strtoupper($c))->all());
            if ($missing) {
                $errs[$f] = __('college.no_course_code', ['codes' => implode(', ', $missing)]);
            }
            if (isset($data['code']) && in_array(strtoupper($data['code']), array_map('strtoupper', $codes), true)) {
                $errs[$f] = __('college.own_requisite_'.$label);
            }
        }

        return $errs;
    }

    public static function syncRequisites(Course $course): void
    {
        $sync = [];
        foreach (['pre', 'co'] as $kind) {
            foreach (Course::whereIn('code', self::codes((string) (self::$pendingRequisites[$kind] ?? '')))->where('id', '!=', $course->id)->pluck('id') as $id) {
                $sync[$id] = ['kind' => $kind];
            }
        }
        $course->requisites()->sync($sync);
        self::$pendingRequisites = [];
    }

    /** Course codes typed on the elective group form, kept between CRUD "saving" and "after_save". */
    public static string $pendingElectives = '';

    /** CRUD validate hook: every code must be a course placed in the chosen curriculum. */
    public static function electiveErrors(array $data): array
    {
        $codes = array_map('strtoupper', self::codes((string) ($data['course_codes'] ?? '')));
        $inCurriculum = CurriculumCourse::where('curriculum_id', $data['curriculum_id'] ?? 0)->with('course')->get()->pluck('course.code')->map(fn ($c) => strtoupper((string) $c))->all();
        $missing = array_diff($codes, $inCurriculum);
        $errs = [];
        if (! $codes) {
            $errs['course_codes'] = __('college.elective_empty');
        } elseif ($missing) {
            $errs['course_codes'] = __('college.elective_not_in_curriculum', ['codes' => implode(', ', $missing)]);
        } elseif ((int) ($data['pick'] ?? 1) > count($codes)) {
            $errs['pick'] = __('college.elective_pick_too_many');
        }

        return $errs;
    }

    public static function syncElectives(ElectiveGroup $g): void
    {
        $want = array_map(fn ($c) => strtoupper(trim($c)), self::codes(self::$pendingElectives));
        $ids = CurriculumCourse::where('curriculum_id', $g->curriculum_id)->with('course')->get()
            ->filter(fn ($i) => in_array(strtoupper((string) $i->course?->code), $want, true))->pluck('course_id');
        DB::transaction(function () use ($g, $ids) {
            CurriculumCourse::where('elective_group_id', $g->id)->update(['elective_group_id' => null]);
            CurriculumCourse::where('curriculum_id', $g->curriculum_id)->whereIn('course_id', $ids)->update(['elective_group_id' => $g->id]);
        });
        self::$pendingElectives = '';
    }

    /** Validation for the school-wide enlistment rules (College settings and the setup wizard). */
    public static function enlistmentRules(): array
    {
        return [
            'college_min_units' => 'nullable|numeric|min:0|max:60',
            'college_max_units' => ['nullable', 'numeric', 'min:0', 'max:60', Rule::when(request()->filled('college_min_units'), 'gte:college_min_units')],
            'college_enlistment_mode' => ['required', Rule::in(array_keys(Program::MODES))],
            'college_approval' => ['required', Rule::in(array_keys(Program::APPROVALS))],
            'apply_all' => 'nullable|boolean',
        ];
    }

    /** Store the enlistment rules; with apply_all every program takes the default mode and approval. @return array the keys handled */
    public static function saveEnlistmentRules(array $d): array
    {
        $keys = ['college_min_units', 'college_max_units', 'college_enlistment_mode', 'college_approval'];
        foreach ($keys as $k) {
            Setting::put($k, (string) ($d[$k] ?? ''));
        }
        if (! empty($d['apply_all'])) {
            Program::query()->get()->each->update(['enlistment_mode' => $d['college_enlistment_mode'], 'approval' => $d['college_approval']]);
        }

        return array_flip([...$keys, 'apply_all']);
    }

    private function guard(): void
    {
        abort_unless(Tertiary::enabled(), 404);
    }

    public function settings()
    {
        $this->guard();

        return view('college.settings', ['S' => fn ($k) => Setting::get($k)]);
    }

    public function saveSettings(Request $r)
    {
        $this->guard();
        $d = $r->validate([
            'college_term_system' => ['required', Rule::in(array_keys(Tertiary::TERM_SYSTEMS))],
            'college_summer' => 'required|boolean',
            'tuition_per_unit' => 'required|boolean',
            'tuition_lecture_rate' => 'required_if:tuition_per_unit,1|nullable|numeric|min:0|max:100000',
            'tuition_lab_rate' => 'required_if:tuition_per_unit,1|nullable|numeric|min:0|max:100000',
        ] + self::enlistmentRules());
        $rules = self::saveEnlistmentRules($d);
        foreach (array_diff_key($d, $rules) as $k => $v) {
            Setting::put($k, (string) (is_bool($v) ? (int) $v : ($v ?? '0')));
        }
        AuditLog::record('college_settings', null, [], $d, 'College settings changed');

        return back()->with('ok', __('college.settings_saved'));
    }

    public function builder(Curriculum $curriculum)
    {
        $this->guard();
        $curriculum->load(['program', 'items.course']);
        $blocks = ProgramMajor::where(fn ($q) => $q->where('program_id', $curriculum->program_id)->where('kind', 'major'))->orWhere('kind', 'minor')->orderBy('kind')->orderBy('name')->get();
        $courses = Course::orderBy('code')->get(['id', 'code', 'title', 'lecture_units', 'lab_units', 'type', 'credited']);

        return view('college.builder', [
            'curriculum' => $curriculum, 'blocks' => $blocks, 'terms' => Tertiary::terms(), 'courses' => $courses,
            'placed' => $curriculum->items->map(fn ($i) => ['course_id' => $i->course_id, 'year' => $i->year_level, 'term' => $i->term, 'block' => $i->program_major_id])->values(),
        ]);
    }

    public function saveBuilder(Request $r, Curriculum $curriculum)
    {
        $this->guard();
        $years = max(1, (int) $curriculum->program->years);
        $d = $r->validate([
            'items' => 'sometimes|array|max:400',
            'items.*.course_id' => 'required|integer|exists:courses,id',
            'items.*.year' => 'required|integer|min:1|max:'.$years,
            'items.*.term' => ['required', 'integer', Rule::in(array_keys(Tertiary::terms()))],
            'items.*.block' => ['nullable', 'integer', Rule::exists('program_majors', 'id')->where(fn ($q) => $q->where('kind', 'minor')->orWhere('program_id', $curriculum->program_id))],
        ]);
        $d['items'] ??= [];
        $seen = [];
        foreach ($d['items'] as $i) {
            $k = $i['course_id'].'-'.($i['block'] ?? 0);
            if (isset($seen[$k])) {
                throw ValidationException::withMessages(['items' => __('college.course_twice')]);
            }
            $seen[$k] = true;
        }
        DB::transaction(function () use ($curriculum, $d) {
            $groups = $curriculum->items()->whereNotNull('elective_group_id')->pluck('elective_group_id', 'course_id'); // elective groups survive a re-save
            $curriculum->items()->delete();
            foreach (array_values($d['items']) as $pos => $i) {
                CurriculumCourse::create(['curriculum_id' => $curriculum->id, 'course_id' => $i['course_id'], 'year_level' => $i['year'], 'term' => $i['term'], 'program_major_id' => $i['block'] ?? null, 'position' => $pos, 'elective_group_id' => $groups[$i['course_id']] ?? null]);
            }
        });

        return redirect()->route('college.builder', $curriculum)->with('ok', __('college.curriculum_saved'));
    }

    public function students(Request $r)
    {
        $this->guard();
        $rows = Enrollment::with(['student', 'gradeLevel', 'program', 'major', 'schoolYear'])
            ->whereHas('gradeLevel', fn ($q) => $q->where('department', 'college'))
            ->when($r->filled('program_id'), fn ($q) => $q->where('program_id', $r->integer('program_id')))
            ->latest('id')->paginate(School::perPage())->withQueryString();

        return view('college.students', ['rows' => $rows, 'programs' => Program::orderBy('code')->pluck('code', 'id')]);
    }

    private function collegeEnrollment(Enrollment $e): Enrollment
    {
        $this->guard();
        abort_unless($e->gradeLevel?->department === 'college', 404);

        return $e;
    }

    public function enrollment(Enrollment $enrollment)
    {
        $e = $this->collegeEnrollment($enrollment);
        $u = auth()->user();
        abort_unless($u->hasRole('admin', 'registrar', 'dean') || ($e->program?->adviser_id !== null && $e->program->adviser_id === $u->id), 403);
        $e->load(['student', 'program', 'major', 'minor', 'curriculum', 'enlistments.course', 'enlistments.enrollment', 'enlistments.offering', 'account']);
        $all = Enlistment::with(['course', 'enrollment'])->whereHas('enrollment', fn ($q) => $q->where('student_id', $e->student_id))->get();

        return view('college.enrollment', [
            'e' => $e, 'terms' => Tertiary::terms(), 'programs' => Program::where('is_active', true)->orderBy('code')->get(),
            'majors' => ProgramMajor::where('kind', 'major')->orderBy('name')->get(), 'minors' => ProgramMajor::where('kind', 'minor')->orderBy('name')->get(),
            'curricula' => Curriculum::where('is_active', true)->orderByDesc('effective_year')->get(),
            'courses' => Course::orderBy('code')->get(['id', 'code', 'title', 'lecture_units', 'lab_units']),
            'gwaTerm' => Tertiary::gwa($e->enlistments), 'gwaAll' => Tertiary::gwa($all),
            'perUnit' => Tertiary::perUnit(),
            'blocks' => CourseOffering::where('school_year_id', $e->school_year_id)->whereNotNull('block_code')->select('block_code')->distinct()->orderBy('block_code')->get(),
            'underMin' => $e->enlistments->pluck('term')->unique()->mapWithKeys(fn ($t) => [$t => CollegeEnlistment::underMinimum($e, (int) $t)])->filter(),
            'offerings' => CourseOffering::with('course')->where('school_year_id', $e->school_year_id)->orderBy('term')->orderBy('code')->get(), 'finance' => School::module('finance'),
        ]);
    }

    public function saveProgram(Request $r, Enrollment $enrollment)
    {
        $e = $this->collegeEnrollment($enrollment);
        $d = $r->validate([
            'program_id' => 'required|exists:programs,id',
            'program_major_id' => ['nullable', Rule::exists('program_majors', 'id')->where('kind', 'major')->where('program_id', $r->input('program_id'))],
            'minor_id' => ['nullable', Rule::exists('program_majors', 'id')->where('kind', 'minor')],
            'curriculum_id' => ['nullable', Rule::exists('curricula', 'id')->where('program_id', $r->input('program_id'))],
        ], ['program_major_id.exists' => __('college.major_mismatch'), 'curriculum_id.exists' => __('college.curriculum_mismatch')]);
        $e->update($d);

        return back()->with('ok', __('college.program_saved'));
    }

    public function enlist(Request $r, Enrollment $enrollment)
    {
        $e = $this->collegeEnrollment($enrollment);
        if ($r->filled('course_offering_id')) {
            $d = $r->validate(['course_offering_id' => ['required', 'integer', Rule::exists('course_offerings', 'id')]]);
            $x = CollegeEnlistment::enlist($e, CourseOffering::findOrFail($d['course_offering_id']));

            return back()->with('ok', __('college.'.match ($x->status) {
                'waitlisted' => 'waitlisted_ok', 'pending' => 'pending_ok', default => 'enlisted_ok'
            }));
        }
        if ($r->filled('block_code')) {
            $d = $r->validate(['block_code' => 'required|string|max:30', 'term' => ['required', 'integer', Rule::in(array_keys(Tertiary::terms()))]]);
            $n = CollegeEnlistment::enlistBlock($e, $d['block_code'], (int) $d['term'])->count();

            return back()->with('ok', __('college.block_ok', ['n' => $n, 'code' => $d['block_code']]));
        }
        $d = $r->validate(['course_id' => 'required|exists:courses,id', 'term' => 'required|integer']);
        Tertiary::enlist($e, Course::with('requisites')->findOrFail($d['course_id']), (int) $d['term']);

        return back()->with('ok', __('college.enlisted_ok'));
    }

    public function drop(Enrollment $enrollment, Enlistment $enlistment)
    {
        $e = $this->collegeEnrollment($enrollment);
        abort_unless($enlistment->enrollment_id === $e->id, 404);
        abort_if($enlistment->grade !== null || $enlistment->grade_code !== null, 422, __('college.graded_no_drop'));
        CollegeEnlistment::drop($enlistment);

        return back()->with('ok', __('college.course_removed'));
    }

    public function approve(Enrollment $enrollment, Enlistment $enlistment)
    {
        $e = $this->collegeEnrollment($enrollment);
        abort_unless($enlistment->enrollment_id === $e->id, 404);
        $step = $enlistment->approval_step;
        $u = auth()->user();
        $isAdviser = $e->program?->adviser_id !== null && $e->program->adviser_id === $u->id;
        abort_unless($step === 'dean' ? $u->hasRole('admin', 'dean') : ($isAdviser || $u->hasRole('admin', 'dean', 'registrar')), 403);
        CollegeEnlistment::approve($enlistment, auth()->id());

        return back()->with('ok', __('college.saved'));
    }

    public function grades(Request $r, Enrollment $enrollment)
    {
        $e = $this->collegeEnrollment($enrollment);
        $d = $r->validate([
            'grades' => 'array', 'grades.*.grade' => 'nullable|numeric|between:0,100',
            'grades.*.code' => ['nullable', Rule::in(array_keys(Enlistment::CODES))],
        ]);
        foreach ($e->enlistments as $x) {
            if (! isset($d['grades'][$x->id])) {
                continue;
            }
            $g = $d['grades'][$x->id];
            $x->update(['grade' => isset($g['code']) && $g['code'] ? null : ($g['grade'] ?? null), 'grade_code' => ($g['code'] ?? null) ?: null]);
        }

        return back()->with('ok', __('college.grades_saved'));
    }

    /** Assess (or reassess) the account; with per-unit tuition the tuition lines come from the enlisted units. */
    public function assess(Enrollment $enrollment)
    {
        $e = $this->collegeEnrollment($enrollment);
        abort_unless(School::module('finance') && auth()->user()->hasRole('admin', 'cashier', 'registrar'), 403);
        $acc = $e->account;
        Billing::assess($e, $acc?->payment_plan, $acc ? $acc->discounts()->pluck('discount_id')->all() : []);

        return back()->with('ok', __('college.assessed'));
    }
}
