<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourseOffering;
use App\Models\Enlistment;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\CollegeEnlistment;
use App\Services\Tertiary;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Portal self-enlistment for college students: pick classes or a whole block within the program's mode,
 * window and unit limit. Every rule is checked again on the server by CollegeEnlistment.
 */
class PortalEnlistController extends Controller
{
    /** The signed-in student's current college enrollment, or null. */
    private function enrollment(): ?Enrollment
    {
        abort_unless(Tertiary::enabled(), 404);
        $e = Student::where('user_id', auth()->id())->first()?->currentEnrollment();

        return $e && $e->gradeLevel?->department === 'college' ? $e->loadMissing('program') : null;
    }

    private function term(Request $r): int
    {
        $terms = Tertiary::terms();

        return array_key_exists($r->integer('term'), $terms) ? $r->integer('term') : (int) array_key_first($terms);
    }

    public function index(Request $r)
    {
        $e = $this->enrollment();
        $terms = Tertiary::terms();
        $term = $this->term($r);
        if (! $e) {
            return view('portal.enlist', ['e' => null, 'terms' => $terms, 'term' => $term]);
        }
        $mine = $e->enlistments()->with('course', 'offering')->where('term', $term)->orderBy('id')->get();
        $offerings = CourseOffering::with('course')->where('school_year_id', $e->school_year_id)->where('term', $term)
            ->where(fn ($q) => $q->whereNull('program_id')->orWhere('program_id', $e->program_id))
            ->whereNotIn('course_id', $mine->pluck('course_id'))->orderBy('code')->get();
        $p = $e->program;

        return view('portal.enlist', [
            'e' => $e, 'terms' => $terms, 'term' => $term, 'mine' => $mine, 'program' => $p,
            'mode' => $p?->enlistment_mode ?: 'block',
            'open' => (bool) $p?->windowOpen(),
            'offerings' => $offerings->whereNull('block_code')->merge($offerings->whereNotNull('block_code'))->values(),
            'blocks' => $offerings->whereNotNull('block_code')->where('program_id', $e->program_id)->pluck('block_code')->unique()->sort()->values(),
            'units' => CollegeEnlistment::termUnits($e, $term), 'max' => $p?->maxUnits(),
            'underMin' => $mine->isNotEmpty() ? CollegeEnlistment::underMinimum($e, $term) : null,
        ]);
    }

    public function store(Request $r)
    {
        $e = $this->enrollment();
        abort_unless($e, 403);
        if ($r->filled('block_code')) {
            $d = $r->validate(['block_code' => 'required|string|max:30', 'term' => ['required', 'integer', Rule::in(array_keys(Tertiary::terms()))]]);
            CollegeEnlistment::checkSelf($e, true);
            $n = CollegeEnlistment::enlistBlock($e, $d['block_code'], (int) $d['term'], true)->count();
            AuditLog::record('self_enlist', $e, [], ['block' => $d['block_code'], 'term' => $d['term']], 'Student enlisted in a block');

            return redirect()->route('portal.enlist', ['term' => $d['term']])->with('ok', __('college.block_ok', ['n' => $n, 'code' => $d['block_code']]));
        }
        $d = $r->validate(['course_offering_id' => ['required', 'integer', Rule::exists('course_offerings', 'id')]]);
        $o = CourseOffering::findOrFail($d['course_offering_id']);
        // Students only see classes for their program (or open to all); refuse anything else.
        abort_if($o->program_id !== null && $o->program_id !== $e->program_id, 403);
        CollegeEnlistment::checkSelf($e, false);
        $x = CollegeEnlistment::enlist($e, $o, true);
        AuditLog::record('self_enlist', $e, [], ['offering' => $o->code, 'course_id' => $o->course_id, 'status' => $x->status], 'Student enlisted in a class');

        return redirect()->route('portal.enlist', ['term' => $o->term])->with('ok', __('college.'.match ($x->status) {
            'waitlisted' => 'waitlisted_ok', 'pending' => 'pending_ok', default => 'enlisted_ok'
        }));
    }

    public function destroy(Enlistment $enlistment)
    {
        $e = $this->enrollment();
        abort_unless($e && $enlistment->enrollment_id === $e->id, 404);
        abort_if($enlistment->grade !== null || $enlistment->grade_code !== null || ! $e->program?->windowOpen(), 422, __('college.cannot_drop'));
        $term = $enlistment->term;
        CollegeEnlistment::drop($enlistment);
        AuditLog::record('self_drop', $e, [], ['course_id' => $enlistment->course_id, 'term' => $term], 'Student dropped a class');

        return redirect()->route('portal.enlist', ['term' => $term])->with('ok', __('college.course_removed'));
    }
}
