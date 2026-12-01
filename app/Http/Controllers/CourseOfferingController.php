<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Services\CollegeEnlistment;
use App\Services\Tertiary;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** College class offerings for a term: schedule, room, seats and wait-list counts. */
class CourseOfferingController extends Controller
{
    public function index(Request $r)
    {
        abort_unless(Tertiary::enabled(), 404);
        $terms = Tertiary::terms();
        $term = array_key_exists($r->integer('term'), $terms) ? $r->integer('term') : (int) array_key_first($terms);
        $sy = SchoolYear::current();
        $rows = CourseOffering::with('course', 'program')
            ->withCount(['enlistments as waitlisted_count' => fn ($q) => $q->where('status', 'waitlisted')])
            ->where('term', $term)->where('school_year_id', $sy?->id)
            ->orderBy('code')->paginate(50)->withQueryString();

        return view('college.offerings', [
            'rows' => $rows, 'terms' => $terms, 'term' => $term,
            'courses' => Course::orderBy('code')->get(['id', 'code', 'title']),
            'programs' => Program::where('is_active', true)->orderBy('code')->pluck('code', 'id'),
        ]);
    }

    public function store(Request $r)
    {
        abort_unless(Tertiary::enabled(), 404);
        $r->merge(['days' => $r->filled('days') ? strtoupper(preg_replace('/\s+/', '', (string) $r->input('days'))) : null]);
        $d = $r->validate([
            'course_id' => 'required|exists:courses,id',
            'term' => ['required', 'integer', Rule::in(array_keys(Tertiary::terms()))],
            'code' => 'required|string|max:30',
            'program_id' => 'nullable|exists:programs,id',
            'year_level' => 'nullable|integer|min:1|max:10',
            'block_code' => 'nullable|string|max:30',
            'capacity' => 'required|integer|min:1|max:1000',
            'room' => 'nullable|string|max:50',
            'days' => ['nullable', 'string', 'max:7', 'regex:/^[MTWHFSU]+$/'],
            'starts_at' => 'nullable|required_with:ends_at|date_format:H:i',
            'ends_at' => 'nullable|required_with:starts_at|date_format:H:i|after:starts_at',
        ]);
        $d['days'] = isset($d['days']) ? implode('', array_unique(str_split($d['days']))) : null;
        CourseOffering::create($d + ['school_year_id' => SchoolYear::current()?->id]);

        return redirect()->route('college.offerings', ['term' => $d['term']])->with('ok', __('college.offering_added'));
    }

    /** Block-section generator: one class per common curriculum course per block, e.g. "BSIT 1-A". */
    public function generate(Request $r)
    {
        abort_unless(Tertiary::enabled(), 404);
        $d = $r->validate([
            'program_id' => 'required|exists:programs,id',
            'year_level' => 'required|integer|min:1|max:10',
            'term' => ['required', 'integer', Rule::in(array_keys(Tertiary::terms()))],
            'blocks' => 'required|integer|min:1|max:20',
            'capacity' => 'required|integer|min:1|max:1000',
        ]);
        $n = CollegeEnlistment::generateBlocks(Program::findOrFail($d['program_id']), (int) $d['year_level'], (int) $d['term'], (int) $d['blocks'], (int) $d['capacity'], SchoolYear::current()?->id);

        return redirect()->route('college.offerings', ['term' => $d['term']])->with('ok', __('college.blocks_made', ['n' => $n]));
    }

    public function destroy(CourseOffering $offering)
    {
        abort_unless(Tertiary::enabled(), 404);
        if ($offering->enlistments()->exists()) {
            return back()->withErrors(['offering' => __('college.offering_has_students')]);
        }
        $offering->delete();

        return back()->with('ok', __('college.offering_deleted'));
    }
}
