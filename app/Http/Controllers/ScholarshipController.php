<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Scholarship;
use App\Models\ScholarshipApplication;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Services\Scholarships;
use Illuminate\Http\Request;

/**
 * Scholarships: families apply from the portal; the registrar, principal or admin reviews.
 * The reason a family writes can hold income or health details (RA 10173), so only reviewers see it and each review is logged.
 */
class ScholarshipController extends Controller
{
    public function index(Request $request)
    {
        $sy = SchoolYear::current();
        $q = ScholarshipApplication::with('scholarship', 'student', 'applicant')->latest();
        $status = $request->query('status', 'pending');
        if ($status !== 'all') {
            $q->where('status', $status);
        }
        if ($request->filled('scholarship_id')) {
            $q->where('scholarship_id', (int) $request->query('scholarship_id'));
        }
        $programs = Scholarship::orderBy('name')->get();

        return view('scholarships.index', [
            'apps' => $q->paginate(25)->withQueryString(),
            'programs' => $programs,
            'taken' => Scholarships::taken($sy?->id),
            'pending' => ScholarshipApplication::where('status', 'pending')->count(),
            'status' => $status,
        ]);
    }

    public function show(ScholarshipApplication $application)
    {
        $application->load('scholarship.discount', 'student', 'applicant', 'decider', 'schoolYear');
        AuditLog::record('scholarship_view', $application, [], [], 'Viewed scholarship application of '.$application->student->full_name);

        return view('scholarships.show', ['app' => $application, 'taken' => Scholarships::taken($application->school_year_id)[$application->scholarship_id] ?? 0]);
    }

    public function decide(Request $request, ScholarshipApplication $application)
    {
        $d = $request->validate(['status' => 'required|in:approved,rejected', 'note' => 'nullable|string|max:500']);
        Scholarships::decide($application, $d['status'], $d['note'] ?? null, $request->user());

        return redirect()->route('scholarships.index')->with('ok', $d['status'] === 'approved'
            ? 'Approved. The family was told.'.($application->scholarship->discount_id ? ' Finance can now apply the '.$application->scholarship->discount?->name.' discount.' : '')
            : 'Marked not approved. The family was told.');
    }

    // ---- portal (students and parents)

    private function kids(Request $request)
    {
        $u = $request->user();

        return $u->role === 'student' ? Student::where('user_id', $u->id)->get() : $u->children()->get();
    }

    public function portal(Request $request)
    {
        $kids = $this->kids($request);

        return view('scholarships.portal', [
            'open' => Scholarship::open()->orderBy('name')->get(),
            'kids' => $kids,
            'mine' => ScholarshipApplication::whereIn('student_id', $kids->pluck('id'))->with('scholarship', 'student')->latest()->get(),
        ]);
    }

    public function apply(Request $request)
    {
        $kids = $this->kids($request);
        $d = $request->validate([
            'scholarship_id' => 'required|integer|exists:scholarships,id',
            'student_id' => ['required', 'integer', 'in:'.$kids->pluck('id')->implode(',')],
            'reason' => 'required|string|min:10|max:2000',
        ], ['student_id.in' => 'Choose one of your children.', 'reason.min' => 'Tell the school a little more (at least 10 characters).']);
        Scholarships::apply(Scholarship::findOrFail($d['scholarship_id']), $kids->firstWhere('id', (int) $d['student_id']), $request->user(), $d['reason']);

        return back()->with('ok', 'Application sent. You will get a notice once the school decides.');
    }

    public function withdraw(Request $request, ScholarshipApplication $application)
    {
        abort_unless($this->kids($request)->contains('id', $application->student_id), 404);
        abort_unless($application->status === 'pending', 409, 'Only applications still waiting can be withdrawn.');
        $application->update(['status' => 'withdrawn']);

        return back()->with('ok', 'Application withdrawn.');
    }
}
