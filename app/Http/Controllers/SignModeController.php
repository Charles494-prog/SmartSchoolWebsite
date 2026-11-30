<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Setting;
use App\Services\Approvals;
use App\Services\Grading;
use Illuminate\Http\Request;

/**
 * Sign Mode (Section 2): one distraction-free, full-screen queue of everything waiting for this person's
 * approval. Big approve / return actions, keyboard shortcuts, bulk approve and a progress counter.
 * Grade submissions today; document requests, leave and class-card imports join as those modules land.
 */
class SignModeController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->hasRole(...Approvals::FINAL_ROLES) || Department::where('head_id', $request->user()->id)->exists(), 403);
        $items = Approvals::pendingFor($request->user())
            ->with('classSubject.subject', 'classSubject.section.gradeLevel', 'classSubject.teacher')
            ->orderBy('updated_at')->limit(200)->get()
            ->map(function ($s) {
                $grades = collect(Grading::sheet($s->classSubject, $s->term))->pluck('quarterly')->filter(fn ($g) => $g !== null);

                return [
                    'id' => $s->id,
                    'kind' => 'Grades',
                    'title' => $s->classSubject->subject->name.' · '.$s->classSubject->section->label(),
                    'meta' => 'Term '.$s->term.' · '.($s->classSubject->teacher?->name ?? 'No teacher').' · '.($s->stage === 'head' ? 'Department head step' : 'Final approval'),
                    'facts' => [
                        ['Students', $grades->count()],
                        ['Average', $grades->isEmpty() ? '–' : number_format($grades->avg(), 1)],
                        ['Below passing', $grades->filter(fn ($g) => $g < (float) Setting::get('passing_grade', '75'))->count()],
                    ],
                    'url' => route('approvals.show', $s),
                    'action' => route('gradebook.review', $s),
                ];
            })->values();

        return view('sign.index', ['items' => $items]);
    }
}
