<?php

namespace App\Http\Controllers;

use App\Models\CardImport;
use App\Notifications\GeneralNotice;
use App\Services\ClassCards;
use App\Support\School;
use Illuminate\Http\Request;

/** Heads, principals, deans (and admin) approve content a teacher wants copied into a class card. */
class CardImportController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(School::allows('classwork'), 404);
        $pending = ClassCards::pendingImportsFor($request->user())->with('classSubject.subject', 'classSubject.section', 'requester')->oldest()->paginate(20);
        $recent = CardImport::whereIn('status', ['applied', 'rejected'])->where('reviewed_by', $request->user()->id)->with('classSubject.subject', 'classSubject.section')->latest('reviewed_at')->limit(10)->get();

        return view('class-cards.imports', compact('pending', 'recent'));
    }

    public function show(Request $request, CardImport $import)
    {
        abort_unless(School::allows('classwork'), 404);
        abort_unless(ClassCards::canReviewImport($request->user(), $import) || $import->requested_by === $request->user()->id, 403);

        return view('class-cards.import', ['import' => $import->load('classSubject.subject', 'classSubject.section', 'requester'), 'canReview' => ClassCards::canReviewImport($request->user(), $import)]);
    }

    public function decide(Request $request, CardImport $import)
    {
        abort_unless(School::allows('classwork'), 404);
        abort_unless(ClassCards::canReviewImport($request->user(), $import), 403);
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|string|max:1000|required_if:decision,reject'], ['note.required_if' => 'Say why, so the teacher knows what to fix.']);

        $count = 0;
        if ($data['decision'] === 'approve') {
            $count = ClassCards::apply($import);
        }
        $import->update(['status' => $data['decision'] === 'approve' ? 'applied' : 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'note' => $data['note'] ?? null]);
        $import->requester?->notify(new GeneralNotice(
            $data['decision'] === 'approve' ? 'Class card import approved' : 'Class card import returned',
            $import->title.($data['note'] ?? '' ? ' – '.$data['note'] : ''),
            route('assignments.class', [$import->class_subject_id, 'tab' => 'outline'], false)
        ));

        return redirect()->route('card-imports.index')->with('ok', $data['decision'] === 'approve' ? 'Approved – '.$count.' posts copied into '.$import->classSubject->label().'.' : 'Returned to the teacher.');
    }
}
