<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClassSubject;
use App\Models\GeneratedForm;
use App\Models\Section;
use App\Services\OfficialForms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Class card > Forms: advisers generate, preview, download and submit official forms. */
class OfficialFormController extends Controller
{
    public function index(Request $request, Section $section)
    {
        abort_unless(OfficialForms::canOpen($request->user(), $section), 403);
        $section->load('gradeLevel', 'schoolYear', 'adviser');
        $adviser = OfficialForms::isAdviser($request->user(), $section);
        $definitions = OfficialForms::definitions();
        $periods = $definitions->mapWithKeys(fn ($d) => [$d->code => OfficialForms::periods($d, $section)]);
        $generated = $adviser
            ? GeneratedForm::with('definition', 'generator')->where('section_id', $section->id)->whereNull('class_subject_id')->latest()->paginate(15)
            : null;
        // E-Class Record: the subject teacher's own classes in this section.
        $classes = ClassSubject::with('subject')->where('section_id', $section->id)->where('teacher_id', $request->user()->id)->get();
        $classDefinitions = $classes->isEmpty() ? collect() : OfficialForms::classDefinitions();
        $termPeriods = collect(range(1, $section->gradeLevel?->terms ?: 4))->mapWithKeys(fn ($t) => ['term-'.$t => 'Term '.$t]);
        $classForms = $classes->isEmpty() ? collect() : GeneratedForm::with('definition', 'classSubject.subject')
            ->whereIn('class_subject_id', $classes->pluck('id'))->latest()->limit(20)->get();
        $back = $request->integer('class') ?: null;

        return view('forms.index', compact('section', 'adviser', 'definitions', 'periods', 'generated', 'back', 'classes', 'classDefinitions', 'termPeriods', 'classForms'));
    }

    public function generateClass(Request $request, ClassSubject $class)
    {
        abort_unless((int) $class->teacher_id === (int) $request->user()->id, 403);
        $data = $request->validate([
            'form' => ['required', Rule::in(OfficialForms::classDefinitions()->pluck('code'))],
            'period' => 'required|string|max:20',
        ]);
        $form = OfficialForms::generateForClass($data['form'], $class, $data['period'], $request->user());

        return redirect()->route('forms.index', $class->section_id)->with('success', $form->definition->name.' is ready to download.');
    }

    public function generate(Request $request, Section $section)
    {
        abort_unless(OfficialForms::isAdviser($request->user(), $section), 403);
        $data = $request->validate([
            'form' => ['required', Rule::in(OfficialForms::definitions()->pluck('code'))],
            'period' => 'required|string|max:20',
        ]);
        $form = OfficialForms::generate($data['form'], $section, $data['period'], $request->user());

        return redirect()->route('forms.index', $section)->with('success', $form->definition->name.' is ready. Check it, then submit.');
    }

    public function download(Request $request, GeneratedForm $form)
    {
        abort_unless(OfficialForms::canUse($request->user(), $form), 403);
        abort_unless(Storage::disk('local')->exists($form->file_path), 404);
        $inline = $request->boolean('preview') && $form->extension() === 'pdf';
        AuditLog::record($inline ? 'viewed' : 'downloaded', $form, [], [], ($inline ? 'Previewed ' : 'Downloaded ').strtoupper($form->definition->code).' (learner records)');
        $name = strtoupper($form->definition->code).'-'.str($form->section?->label())->slug().'-'.$form->period.'.'.$form->extension();

        return $inline
            ? response()->file(Storage::disk('local')->path($form->file_path), ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'"'])
            : Storage::disk('local')->download($form->file_path, $name);
    }

    public function submit(Request $request, GeneratedForm $form)
    {
        abort_unless(OfficialForms::canUse($request->user(), $form), 403);
        OfficialForms::submit($form);

        return back()->with('success', 'Submitted. The school head can now review it.');
    }

    /** School head's queue: submitted forms to approve or return, and approved (locked) forms. */
    public function queue(Request $request)
    {
        abort_unless(OfficialForms::canReview($request->user()), 403);
        $with = ['definition', 'section.gradeLevel', 'generator', 'classSubject.subject'];
        $pending = GeneratedForm::with($with)->where('status', 'submitted')->orderBy('submitted_at')->paginate(20, ['*'], 'pending');
        $locked = GeneratedForm::with([...$with, 'reviewer'])->whereNotNull('locked_at')->latest('approved_at')->paginate(10, ['*'], 'locked');

        return view('forms.review', compact('pending', 'locked'));
    }

    public function review(Request $request, GeneratedForm $form)
    {
        abort_unless(OfficialForms::canReview($request->user()), 403);
        $data = $request->validate(['action' => 'required|in:approve,return', 'remarks' => 'nullable|required_if:action,return|string|max:500'],
            ['remarks.required_if' => 'Write a comment so the adviser knows what to fix.']);
        OfficialForms::review($form, $data['action'], $data['remarks'] ?? null, $request->user());

        return back()->with('success', $data['action'] === 'approve' ? 'Approved and locked.' : 'Returned to the adviser with your comment.');
    }

    public function unlock(Request $request, GeneratedForm $form)
    {
        abort_unless(OfficialForms::canReview($request->user()), 403);
        $data = $request->validate(['reason' => 'required|string|min:5|max:300'], ['reason.required' => 'Say why the form is being unlocked.']);
        OfficialForms::unlock($form, $data['reason'], $request->user());

        return back()->with('success', 'Unlocked. The adviser can make a corrected copy and submit it again.');
    }
}
