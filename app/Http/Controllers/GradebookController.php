<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\Award;
use App\Models\AwardNomination;
use App\Models\ClassSubject;
use App\Models\GradeLevel;
use App\Models\GradeSubmission;
use App\Models\GradingRequest;
use App\Models\SchoolYear;
use App\Models\Score;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\Approvals;
use App\Services\Grading;
use App\Services\Honors;
use App\Support\GradeComponents;
use App\Support\GradeScale;
use App\Support\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class GradebookController extends Controller
{
    private function authorizeClass(ClassSubject $cs): void
    {
        $u = auth()->user();
        abort_unless($u->hasRole(Role::ADMIN, Role::REGISTRAR) || $cs->teacher_id === $u->id, 403, 'Only the subject teacher can open this gradebook.');
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $sy = SchoolYear::current();
        $q = ClassSubject::with(['subject', 'section.gradeLevel', 'teacher', 'submissions'])->withCount(['assessments as t1' => fn ($a) => $a->where('term', 1), 'assessments as t2' => fn ($a) => $a->where('term', 2), 'assessments as t3' => fn ($a) => $a->where('term', 3), 'assessments as t4' => fn ($a) => $a->where('term', 4)])->whereHas('section', fn ($s) => $s->where('school_year_id', $sy?->id));
        if ($u->role === Role::TEACHER) {
            $q->where('teacher_id', $u->id);
        }
        $all = $q->get()->sortBy(fn ($c) => [$c->section->gradeLevel->sort_order, $c->section->name, $c->subject->name]);
        $levels = $all->groupBy(fn ($c) => $c->section->grade_level_id)->map(fn ($g) => $g->first()->section->gradeLevel->name);
        $classes = $all->when($request->filled('level'), fn ($c) => $c->filter(fn ($x) => $x->section->grade_level_id == $request->level))
            ->when($request->filled('section'), fn ($c) => $c->where('section_id', (int) $request->section));

        return view('gradebook.index', [
            'classes' => $classes,
            'levels' => $levels,
            'sectionsList' => $all->when($request->filled('level'), fn ($c) => $c->filter(fn ($x) => $x->section->grade_level_id == $request->level))->mapWithKeys(fn ($c) => [$c->section_id => $c->section->label()]),
            'weightRequests' => $u->isAdmin() ? GradingRequest::with('classSubject.subject', 'classSubject.section.gradeLevel', 'requester')->where('status', 'pending')->latest()->get() : collect(),
            'pending' => $u->hasRole(Role::ADMIN, Role::REGISTRAR) ? GradeSubmission::with('classSubject.subject', 'classSubject.section', 'classSubject.teacher')->where('status', 'submitted')->get() : collect(),
        ]);
    }

    public function show(Request $request, ClassSubject $class)
    {
        $this->authorizeClass($class);
        $class->load('subject', 'section.gradeLevel', 'teacher');
        $terms = $class->section->gradeLevel->terms ?: 4;
        $term = min(max((int) $request->query('term', 1), 1), $terms);

        return view('gradebook.show', [
            'cs' => $class,
            'term' => $term,
            'terms' => $terms,
            'assessments' => $class->assessments()->where('term', $term)->orderBy('component')->orderBy('id')->get(),
            'scores' => Score::whereIn('assessment_id', $class->assessments()->where('term', $term)->select('id'))->get()->groupBy('student_id')->map->keyBy('assessment_id'),
            'sheet' => Grading::sheet($class, $term),
            'levelId' => $class->section->grade_level_id, // the scale and passing score are resolved once for this section's level
            'pass' => GradeScale::passing($class->section->grade_level_id),
            'submission' => $class->submissions()->where('term', $term)->first(),
            'weightRequest' => $class->gradingRequests()->latest()->first(),
        ]);
    }

    public function addAssessment(Request $request, ClassSubject $class)
    {
        $this->authorizeClass($class);
        $data = $request->validate([
            'term' => 'required|integer|min:1|max:6',
            'component' => ['required', Rule::in(array_keys(GradeComponents::scorable($class->subject->grade_level_id)))],
            'title' => 'required|max:120',
            'max_score' => 'required|numeric|min:1|max:1000',
            'given_on' => 'nullable|date',
        ]);
        abort_if($class->isLocked((int) $data['term']), 403, 'Grades for this term were already submitted.');
        $class->assessments()->create($data);

        return redirect()->route('gradebook.show', [$class, 'term' => $data['term']])->with('ok', 'Added "'.$data['title'].'". Enter the scores below.');
    }

    public function deleteAssessment(Assessment $assessment)
    {
        $this->authorizeClass($assessment->classSubject);
        abort_if($assessment->classSubject->isLocked($assessment->term), 403);
        $term = $assessment->term;
        $cs = $assessment->classSubject;
        $assessment->scores()->get()->each->delete(); // audited one by one
        $assessment->delete();

        return redirect()->route('gradebook.show', [$cs, 'term' => $term])->with('ok', 'Assessment deleted.');
    }

    public function saveScores(Request $request, ClassSubject $class)
    {
        $this->authorizeClass($class);
        $term = (int) $request->input('term', 1);
        abort_if($class->isLocked($term), 403, 'Grades for this term were already submitted.');
        $assessments = $class->assessments()->where('term', $term)->get()->keyBy('id');
        $studentIds = $class->section->students()->pluck('students.id')->all();
        $errors = [];
        DB::transaction(function () use ($request, $assessments, $studentIds, &$errors) {
            foreach ((array) $request->input('scores', []) as $aid => $byStudent) {
                $a = $assessments[$aid] ?? null;
                if (! $a) {
                    continue;
                }
                foreach ((array) $byStudent as $sid => $val) {
                    if (! in_array((int) $sid, $studentIds, true)) {
                        continue;
                    }
                    $val = trim((string) $val);
                    if ($val !== '' && (! is_numeric($val) || $val < 0 || $val > $a->max_score)) {
                        $errors["scores.$aid.$sid"] = "Score must be 0–{$a->max_score}.";

                        continue;
                    }
                    $score = Score::firstOrNew(['assessment_id' => $a->id, 'student_id' => $sid]);
                    $new = $val === '' ? null : round((float) $val, 2);
                    if (! $score->exists && $new === null) {
                        continue;
                    }
                    if ($score->exists && (float) $score->score === (float) $new && ($score->score === null) === ($new === null)) {
                        continue;
                    }
                    $score->score = $new;
                    $score->save(); // every change is written to the audit log
                }
            }
        });
        if ($errors) {
            return back()->withInput()->withErrors($errors)->with('error', count($errors).' score(s) were out of range and not saved.');
        }

        return back()->with('ok', 'Scores saved.');
    }

    public function submit(Request $request, ClassSubject $class)
    {
        $this->authorizeClass($class);
        $term = (int) $request->input('term');
        $sub = GradeSubmission::updateOrCreate(['class_subject_id' => $class->id, 'term' => $term], ['status' => 'submitted', 'stage' => 'final', 'submitted_by' => auth()->id(), 'remarks' => null, 'head_approved_by' => null, 'head_approved_at' => null]);
        $sub->update(['stage' => Approvals::firstStage($sub->load('classSubject.subject'))]);
        Notification::send(Approvals::reviewersFor($sub),
            new GeneralNotice('Grades submitted', "{$class->subject->name} – {$class->section->label()} (term $term) by ".auth()->user()->name, route('approvals.show', $sub, false)));

        return back()->with('ok', $sub->stage === 'head' ? 'Grades submitted. Your department head reviews them first, then the principal.' : 'Grades submitted for approval. Editing is locked unless they are returned.');
    }

    public function review(Request $request, GradeSubmission $submission)
    {
        abort_unless(Approvals::canReview(auth()->user(), $submission) || ($request->input('action') === 'return' && auth()->user()->hasRole(...Approvals::FINAL_ROLES)), 403);
        $data = $request->validate(['action' => 'required|in:approve,return', 'remarks' => 'nullable|required_if:action,return|max:500'],
            ['remarks.required_if' => 'Write a comment so the teacher knows what to fix.']);
        abort_unless($submission->status === 'submitted' || $data['action'] === 'return', 409, 'These grades were already reviewed.');
        $this->decide($submission, $data['action'], $data['remarks'] ?? null);
        $msg = $data['action'] === 'approve' ? 'Approved.' : 'Returned to the teacher (editing unlocked).';

        return $request->input('back') === 'queue' ? redirect()->route('approvals.index', ['term' => $submission->term])->with('ok', $msg) : back()->with('ok', $msg);
    }

    /** The approval rule itself – used by the single and the bulk approve. */
    public function decide(GradeSubmission $submission, string $action, ?string $remarks): void
    {
        $cs = $submission->classSubject;
        if ($action === 'approve' && $submission->stage === 'head') {
            // Head approved: on to the principal/dean for the final say.
            $submission->update(['stage' => 'final', 'head_approved_by' => auth()->id(), 'head_approved_at' => now(), 'remarks' => $remarks]);
            Notification::send(Approvals::reviewersFor($submission), new GeneralNotice('Grades ready for final approval',
                "{$cs->subject->name} – {$cs->section->label()} term {$submission->term}, approved by ".auth()->user()->name, route('approvals.show', $submission, false)));

            return;
        }
        $submission->update(['status' => $action === 'approve' ? 'approved' : 'returned', 'approved_by' => auth()->id(), 'remarks' => $remarks]);
        if ($cs->teacher) {
            $cs->teacher->notify(new GeneralNotice(
                $action === 'approve' ? 'Grades approved' : 'Grades returned for correction',
                "{$cs->subject->name} – {$cs->section->label()} term {$submission->term}".($remarks ? ': '.$remarks : ''),
                route('gradebook.show', [$cs, 'term' => $submission->term], false)));
        }
    }

    /**
     * Change how this class is graded. The admin applies it at once; a teacher's change waits for the admin's approval.
     */
    public function requestWeights(Request $request, ClassSubject $class)
    {
        $this->authorizeClass($class);
        $u = $request->user();
        $keys = array_keys(GradeComponents::all($class->subject->grade_level_id));
        $data = $request->validate([
            'w' => 'required|array', 'w.*' => 'nullable|integer|min:0|max:100',
            'scope' => 'nullable|in:all,term', 'term' => 'nullable|integer|min:1|max:6',
            'reason' => [$u->isAdmin() ? 'nullable' : 'required', 'max:1000'],
        ], ['reason.required' => 'Tell the admin why you want this change.']);
        $weights = collect($keys)->mapWithKeys(fn ($k) => [$k => (int) ($data['w'][$k] ?? 0)])->all();
        if (array_sum($weights) !== 100) {
            return back()->withInput()->withErrors(['w' => 'The parts must add up to 100%. Right now they add up to '.array_sum($weights).'%.']);
        }
        $term = ($data['scope'] ?? 'all') === 'term' ? (int) ($data['term'] ?? 0) ?: null : null;
        $w = GradeComponents::split($weights);
        if ($u->isAdmin()) {
            $this->applyWeights($class, $w, $term);

            return back()->with('ok', ($term ? 'Grading changed for this grading period only.' : 'Grading changed for this class.').' Grades are recomputed with the new weights.');
        }
        $class->gradingRequests()->where('status', 'pending')->update(['status' => 'rejected', 'review_note' => 'Replaced by a newer request']);
        $req = $class->gradingRequests()->create($w + ['term' => $term, 'requested_by' => $u->id, 'reason' => $data['reason']]);
        Notification::send(User::where('role', Role::ADMIN)->where('is_active', true)->get(), new GeneralNotice(
            'Grading change request', "{$u->name} wants to change grading for {$class->subject->name} – {$class->section->label()}.", route('gradebook.index', [], false)));

        return back()->with('ok', 'Request sent to the admin. The current weights stay in use until it is approved.');
    }

    /** Save weights on a class: for every grading period, or for one period only. */
    private function applyWeights(ClassSubject $class, array $w, ?int $term): void
    {
        if ($term) {
            $flat = ['ww' => $w['ww_weight'], 'pt' => $w['pt_weight'], 'qa' => $w['qa_weight'], 'at' => $w['at_weight']] + (array) ($w['extra_weights'] ?? []);
            $class->update(['term_weights' => array_replace((array) $class->term_weights, [$term => $flat])]);

            return;
        }
        $class->update($w);
    }

    public function reviewWeights(Request $request, GradingRequest $gradingRequest)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only the admin can approve grading changes.');
        $data = $request->validate(['action' => 'required|in:approve,reject', 'note' => 'nullable|max:500']);
        abort_unless($gradingRequest->status === 'pending', 409);
        $gradingRequest->update(['status' => $data['action'] === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $data['note'] ?? null]);
        $cs = $gradingRequest->classSubject;
        if ($data['action'] === 'approve') {
            $this->applyWeights($cs, $gradingRequest->only(['ww_weight', 'pt_weight', 'qa_weight', 'at_weight', 'extra_weights']), $gradingRequest->term);
        }
        $gradingRequest->requester->notify(new GeneralNotice(
            $data['action'] === 'approve' ? 'Grading change approved' : 'Grading change not approved',
            "{$cs->subject->name} – {$cs->section->label()}".(($data['note'] ?? '') ? ': '.$data['note'] : ''), route('gradebook.show', $cs, false)));

        return back()->with('ok', $data['action'] === 'approve' ? 'Approved – the new weights are now used for this class.' : 'Request declined.');
    }

    public function resetWeights(ClassSubject $class)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $class->update(['ww_weight' => null, 'pt_weight' => null, 'qa_weight' => null, 'at_weight' => null, 'extra_weights' => null, 'term_weights' => null]);

        return back()->with('ok', 'This class uses the subject\'s standard weights again.');
    }

    public function honors(Request $request)
    {
        $u = $request->user();
        $sy = SchoolYear::current();
        $all = Section::where('school_year_id', $sy?->id)->with('gradeLevel', 'schoolYear')->get()->sortBy(fn ($s) => [$s->gradeLevel->sort_order, $s->name])->values();
        $isAdmin = $u->hasRole(Role::ADMIN, Role::REGISTRAR);
        $seesAll = $isAdmin || $u->hasRole(Role::PRINCIPAL, Role::DEAN); // principals and deans read every section
        // Teachers see their advisory class; the admin and registrar supervise every section.
        $mine = $seesAll ? $all : $all->where('adviser_id', $u->id)->values();
        // Sections that actually have grades – so the page never opens on an empty class.
        $graded = $mine->filter(fn ($s) => Assessment::whereIn('class_subject_id', $s->classSubjects()->select('id'))->exists())->values();
        $scope = in_array($request->query('scope'), ['section', 'level', 'school'], true) ? $request->query('scope') : ($seesAll ? 'level' : 'section');
        if (! $seesAll && $scope === 'school') {
            $scope = 'level';
        }
        $section = $mine->firstWhere('id', (int) $request->query('section_id'));
        $levelId = (int) $request->query('level_id') ?: ($section?->grade_level_id ?? ($graded->first() ?? $mine->first())?->grade_level_id);
        if (! $seesAll) {
            $section = $mine->first();                        // a teacher's advisory
            $levelId = $section?->grade_level_id;
        } elseif ($scope === 'section' && ! $section) {
            $section = $graded->firstWhere('grade_level_id', $levelId) ?? $mine->firstWhere('grade_level_id', $levelId);
        }
        $sections = match ($scope) {
            'school' => $graded->isNotEmpty() ? $graded : $all,
            'level' => $all->where('grade_level_id', $levelId)->values(),
            default => $section ? collect([$section]) : collect(),
        };
        $section ??= $sections->first();
        $terms = $section?->gradeLevel->terms ?: 4;
        if ($request->query('term') === 'final') {
            $term = null;
        } elseif ($request->filled('term')) {
            $term = min(max((int) $request->query('term'), 1), $terms);
        } else {
            // Default: the latest grading period whose classes are all submitted, else the first.
            $classes = ClassSubject::whereIn('section_id', $sections->pluck('id'))->get();
            $done = $classes->isEmpty() ? null : collect(range($terms, 1))->first(fn ($t) => $classes->every(fn ($cs) => $cs->isLocked($t)));
            $term = $done ?? 1;
        }
        $rows = Honors::rows($sections, $term);
        // Perfect attendance and special awards: the section only (or everything the admin is looking at).
        $own = $scope === 'section' ? collect([$section])->filter() : $sections;

        $n = $scope === 'section' ? Honors::topN($section) : Honors::topN(null, $scope === 'level' ? (int) $levelId : null);
        // One level up, for the "also Top 2 in the whole grade level / school" surprises in the show.
        $upRows = match ($scope) {
            'section' => $section ? Honors::rows($all->where('grade_level_id', $section->grade_level_id)->values(), $term) : collect(),
            'level' => $seesAll ? Honors::rows($graded, $term) : collect(),
            default => collect(),
        };
        $levelRank = Honors::top($upRows, Honors::topN())->mapWithKeys(fn ($r) => [$r['enrollment']->student_id => $r['rank']]);
        $levelSubject = Honors::bestPerSubject($upRows)->map(fn ($list) => $list->mapWithKeys(fn ($r) => [$r['enrollment']->student_id => $r['place']]));
        // Overall show: each grade level's top 3, then the school's top N.
        $byLevel = $scope === 'school' ? $rows->groupBy(fn ($r) => $r['section']->grade_level_id)->map(fn ($g) => ['level' => $g->first()['section']->gradeLevel, 'top' => Honors::top($g, 3)])->sortBy(fn ($x) => $x['level']->sort_order)->values() : collect();
        $levels = GradeLevel::whereIn('id', $mine->pluck('grade_level_id'))->orderBy('sort_order')->get();

        return view('gradebook.honors', [
            'sections' => $mine->where('grade_level_id', $levelId)->mapWithKeys(fn ($s) => [$s->id => $s->label()]),
            'section' => $section, 'scope' => $scope, 'terms' => $terms, 'term' => $term, 'n' => $n, 'levels' => $levels, 'levelId' => $levelId, 'isAdmin' => $isAdmin,
            'levelRank' => $levelRank, 'levelSubject' => $levelSubject, 'levelN' => Honors::topN(), 'byLevel' => $byLevel,
            'canPlay' => $scope === 'section' || $seesAll,
            'canSetN' => $section && ($u->hasRole(Role::ADMIN, Role::REGISTRAR) || $section->adviser_id === $u->id),
            'top' => Honors::top($rows, $n),
            'ranked' => $rows->whereNotNull('average')->where('failed', false)->count(),
            'private' => $rows->where('failed', true)->count(),
            'bestSubject' => Honors::bestPerSubject($rows),
            'perfect' => Honors::perfectAttendance($own, $term),
            'approved' => Honors::nominations($own, $term, 'approved'),
            'pending' => $u->hasRole(Role::ADMIN, Role::REGISTRAR) ? Honors::nominations($all, null, 'pending') : AwardNomination::with('award', 'student')->where('nominated_by', $u->id)->where('status', 'pending')->get(),
            'awards' => Award::orderBy('name')->get(),
            'nominees' => $section ? $section->students()->get() : collect(),
        ]);
    }

    /** A student's "journey to the top": every graded item and grade, per subject, for a period. Staff only. */
    public function journey(Request $request, Student $student)
    {
        abort_unless($request->user()->hasRole(Role::ADMIN, Role::REGISTRAR, Role::TEACHER, Role::PRINCIPAL, Role::DEAN), 403);
        $e = $student->currentEnrollment();
        abort_unless($e?->section, 404);
        $terms = $e->section->gradeLevel->terms ?: 4;
        $term = $request->query('term') === 'final' ? null : min(max((int) $request->query('term', 1), 1), $terms);
        $classes = $e->section->classSubjects()->with('subject', 'section.gradeLevel', 'assessments', 'teacher')->get()->sortBy('subject.name');
        $rc = Grading::reportCard($e, $classes);
        abort_if(collect($rc['subjects'])->contains(fn ($s) => collect($term ? [$s['terms'][$term] ?? null] : [Grading::runningFinal($s['terms'])])->filter(fn ($g) => $g !== null && $g < $rc['passing'])->isNotEmpty())
            && ! $request->user()->canViewStudent($student), 403, 'This student\'s grades are private.');
        $scores = Score::where('student_id', $student->id)->whereIn('assessment_id', $classes->flatMap->assessments->pluck('id'))->get()->keyBy('assessment_id');
        $subjects = $classes->map(fn ($cs) => [
            'cs' => $cs,
            'terms' => Grading::studentTerms($cs, $student),
            'items' => $cs->assessments->when($term, fn ($c) => $c->where('term', $term))->sortBy('given_on')->map(fn ($a) => ['a' => $a, 'score' => $scores[$a->id]->score ?? null])->values(),
        ]);
        $lockedTerms = collect(range(1, $terms))->filter(fn ($t) => $classes->every(fn ($cs) => $cs->isLocked($t)))->values();
        $avgByTerm = collect(range(1, $terms))->mapWithKeys(function ($t) use ($subjects) {
            $g = $subjects->map(fn ($s) => $s['terms'][$t] ?? null);

            return [$t => $g->contains(null) ? null : round($g->avg(), 2)];
        });

        return view('gradebook.journey', compact('student', 'e', 'terms', 'term', 'subjects', 'avgByTerm', 'rc', 'lockedTerms'));
    }

    /** Advisers set their own section's list length (Top 10, 15, 20…) – no approval needed. */
    public function setTopN(Request $request, Section $section)
    {
        $u = $request->user();
        abort_unless($u->hasRole(Role::ADMIN, Role::REGISTRAR) || $section->adviser_id === $u->id, 403);
        $n = $request->validate(['n' => 'nullable|integer|between:3,100'])['n'] ?? null;
        Setting::put('honors_top_n_section_'.$section->id, $n ? (string) $n : '');

        return back()->with('ok', $n ? "This section now shows the top {$n}." : 'Using the school\'s setting again.');
    }

    /** Admins and advisers can add awards to the list (e.g. "Best in Science Fair"). */
    public function saveAward(Request $request)
    {
        abort_unless($request->user()->hasRole(Role::ADMIN, Role::REGISTRAR, Role::TEACHER), 403);
        $d = $request->validate(['name' => 'required|max:100', 'description' => 'nullable|max:255']);
        Award::create($d);

        return back()->with('ok', 'Award added.');
    }

    public function toggleAward(Request $request, Award $award)
    {
        abort_unless($request->user()->hasRole(Role::ADMIN, Role::REGISTRAR), 403);
        $award->update(['is_active' => ! $award->is_active]);

        return back()->with('ok', $award->is_active ? 'Award turned on.' : 'Award turned off.');
    }

    /** Teachers suggest an award for a student; the admin approves it. */
    public function nominate(Request $request)
    {
        $u = $request->user();
        $d = $request->validate(['award_id' => 'required|exists:awards,id', 'student_id' => 'required|exists:students,id', 'term' => 'nullable|integer|min:1|max:6', 'reason' => 'nullable|max:1000']);
        $student = Student::findOrFail($d['student_id']);
        abort_unless($u->hasRole(Role::ADMIN, Role::REGISTRAR) || $student->currentEnrollment()?->section?->adviser_id === $u->id, 403, 'Only the adviser can suggest awards for this student.');
        // Advisers give section awards themselves – no approval needed.
        $isAdmin = true;
        AwardNomination::create($d + ['school_year_id' => SchoolYear::current()->id, 'nominated_by' => $u->id, 'status' => 'approved', 'reviewed_by' => $u->id]);
        if (! $isAdmin) {
            Notification::send(User::whereIn('role', [Role::ADMIN, Role::REGISTRAR])->where('is_active', true)->get(), new GeneralNotice('Award suggestion', $u->name.' suggested '.$student->full_name.' for an award.', route('honors', ['tab' => 'awards'], false)));
        }

        return back()->with('ok', 'Award given to '.$student->full_name.'.');
    }

    public function reviewNomination(Request $request, AwardNomination $nomination)
    {
        abort_unless($request->user()->hasRole(Role::ADMIN, Role::REGISTRAR), 403);
        $ok = $request->validate(['action' => 'required|in:approve,reject'])['action'] === 'approve';
        $nomination->update(['status' => $ok ? 'approved' : 'rejected', 'reviewed_by' => $request->user()->id]);

        return back()->with('ok', $ok ? 'Award approved.' : 'Suggestion declined.');
    }
}
