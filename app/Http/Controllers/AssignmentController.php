<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\CardImport;
use App\Models\CardPackage;
use App\Models\ClassSubject;
use App\Models\SchoolYear;
use App\Models\Score;
use App\Models\Student;
use App\Models\Submission;
use App\Notifications\GeneralNotice;
use App\Services\ClassCards;
use App\Services\FilePreview;
use App\Support\Classwork;
use App\Support\GradeComponents;
use App\Support\LiveReports;
use App\Support\Role;
use App\Support\School;
use App\Support\Trash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Class cards (Online mode): one card per class. Teachers post announcements, documents and classwork;
 * classwork can count toward a gradebook component, so graded work shows up in the gradebook by itself.
 */
class AssignmentController extends Controller
{
    private function classes()
    {
        $u = auth()->user();

        return ClassSubject::with('subject', 'section.gradeLevel')->whereHas('section', fn ($s) => $s->where('school_year_id', SchoolYear::current()?->id))
            ->when($u->role === Role::TEACHER, fn ($q) => $q->where('teacher_id', $u->id))->get();
    }

    private function own(Assignment $a): void
    {
        $u = auth()->user();
        abort_unless($u->hasRole(Role::ADMIN, Role::REGISTRAR) || $a->classSubject->teacher_id === $u->id, 403);
    }

    private function staffMayOpen(Assignment $a): bool
    {
        $u = auth()->user();

        return $u->hasRole(Role::ADMIN, Role::REGISTRAR, Role::PRINCIPAL, Role::DEAN, Role::HEAD)
            || ($u->role === Role::TEACHER && in_array((int) $a->classSubject->section_id, array_map(intval(...), $u->teacherSectionIds()), true));
    }

    private function onlineOnly(): void
    {
        abort_unless(School::allows('classwork'), 404);
    }

    public function index()
    {
        if (! School::allows('classwork')) {
            return redirect()->route('gradebook.index')->with('ok', 'Class cards and assignments are for Online mode. In Offline (LAN) mode, enter scores here and submit each grading period to the admin.');
        }
        $classes = $this->classes()->load('teacher', 'slots')->loadCount(['assignments' => fn ($q) => $q->whereNotIn('type', ['announcement', 'material'])]);
        $ids = $classes->pluck('id');
        $toReview = Submission::whereNull('submissions.score')->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')->whereNull('assignments.deleted_at')->whereIn('assignments.class_subject_id', $ids)
            ->selectRaw('assignments.class_subject_id, count(*) as n')->groupBy('assignments.class_subject_id')->pluck('n', 'class_subject_id');
        $next = Assignment::whereIn('class_subject_id', $ids)->whereNotNull('due_at')->where('due_at', '>=', now())->orderBy('due_at')->get()->groupBy('class_subject_id')->map->first();

        return view('assignments.index', compact('classes', 'toReview', 'next'));
    }

    public function classroom(Request $request, ClassSubject $class)
    {
        $this->onlineOnly();
        abort_unless($this->classes()->contains('id', $class->id), 403);
        $class->load('subject', 'section.gradeLevel', 'teacher', 'slots');
        $students = $class->section->students()->get();
        $posts = $class->assignments()->with(['comments.user', 'reads.user'])->withCount(['submissions', 'submissions as graded_count' => fn ($q) => $q->whereNotNull('score')])->latest()->get();
        $terms = $class->section->gradeLevel->terms ?: 4;

        $mutedIds = DB::table('class_comment_mutes')->where('class_subject_id', $class->id)->pluck('user_id')->all();

        $outline = ClassCards::outline($class, $posts);
        $packages = CardPackage::where('created_by', auth()->id())->latest()->limit(20)->get(['id', 'title', 'item_count', 'created_at']);
        $imports = CardImport::where('class_subject_id', $class->id)->latest()->limit(5)->get(['id', 'title', 'status', 'item_count', 'created_at', 'note']);

        return view('assignments.class', compact('class', 'students', 'posts', 'terms', 'mutedIds', 'outline', 'packages', 'imports'));
    }

    public function store(Request $request)
    {
        $this->onlineOnly();
        $data = $request->validate([
            'class_subject_id' => 'required|exists:class_subjects,id',
            'type' => ['required', Rule::in(array_keys(Classwork::TYPES))],
            'title' => 'required|max:150', 'instructions' => 'nullable|max:10000',
            'due_at' => 'nullable|date', 'max_score' => 'nullable|numeric|min:1|max:1000',
            'component' => ['nullable', Rule::in(array_keys(GradeComponents::scorable(ClassSubject::find($request->input('class_subject_id'))?->subject?->grade_level_id)))], 'term' => 'nullable|required_with:component|integer|min:1|max:6',
            'body_html' => 'nullable|max:200000',
            'attachment' => 'nullable|file|max:20480|mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,txt,zip,jpg,jpeg,png,gif,webp,mp4,webm,mov',
        ]);
        $class = ClassSubject::with('subject', 'section.gradeLevel')->findOrFail($data['class_subject_id']);
        abort_unless($this->classes()->contains('id', $class->id), 403);
        if (Classwork::gradable($data['type'])) {
            $request->validate(['due_at' => 'required|date', 'max_score' => 'required|numeric|min:1']);
        } else {
            $data['due_at'] = $data['max_score'] = $data['component'] = $data['term'] = null;
        }
        if (empty($data['component'])) {
            $data['component'] = $data['term'] = null;
        } elseif ($class->isLocked((int) $data['term'])) {
            return back()->withInput()->with('error', School::term((int) $data['term'], $class->section->gradeLevel->terms).' grades are already submitted, so new work can\'t count toward it. Pick another grading period or "Not included".');
        }
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('assignments', 'local');
            FilePreview::queue($data['attachment_path']);
        }
        unset($data['attachment']);

        $a = DB::transaction(function () use ($data, $class) {
            $a = Assignment::create($data);
            if ($a->component) {
                $assessment = Assessment::create(['class_subject_id' => $class->id, 'term' => $a->term, 'component' => $a->component, 'title' => $a->title, 'max_score' => $a->max_score, 'given_on' => ($a->due_at ?? now())->toDateString()]);
                $a->update(['assessment_id' => $assessment->id]);
            }

            return $a;
        });

        $label = Classwork::TYPES[$a->type][0];
        $students = $class->section->students()->with('user')->get();
        Notification::send($students->pluck('user')->filter(), new GeneralNotice('New '.strtolower($label).': '.$a->title, $class->subject->name.($a->due_at ? ' · due '.$a->due_at->format('M d g:i A') : ''), route('portal.class', $class, false)));

        if ($a->type === 'quiz') {
            return redirect()->route('quiz.edit', $a)->with('ok', 'Quiz created – now add the questions (or import GIFT).');
        }

        return redirect()->route('assignments.class', $class)->with('ok', $label.' posted'.($a->component ? ' – it is now a column in the gradebook.' : '.'));
    }

    /** Edit a post. Changing where it counts moves its gradebook column (unless that period is already submitted). */
    public function update(Request $request, Assignment $assignment)
    {
        $this->onlineOnly();
        $this->own($assignment);
        $data = $request->validate([
            'title' => 'required|max:150', 'instructions' => 'nullable|max:10000', 'due_at' => 'nullable|date', 'max_score' => 'nullable|numeric|min:1|max:1000',
            'component' => ['nullable', Rule::in(array_keys(GradeComponents::scorable($assignment->classSubject->subject->grade_level_id)))], 'term' => 'nullable|required_with:component|integer|min:1|max:6', 'body_html' => 'nullable|max:200000',
            'attachment' => 'nullable|file|max:20480|mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,txt,zip,jpg,jpeg,png,gif,webp,mp4,webm,mov', 'remove_attachment' => 'boolean',
        ]);
        $cs = $assignment->classSubject;
        $graded = Classwork::gradable($assignment->type);
        if (! $graded) {
            $data['due_at'] = $data['max_score'] = $data['component'] = $data['term'] = null;
        }
        $data['component'] = $data['component'] ?: null;
        $data['term'] = $data['component'] ? (int) $data['term'] : null;
        foreach (array_filter([$assignment->term, $data['term']]) as $t) {
            if ($cs->isLocked((int) $t) && ($assignment->component !== $data['component'] || (int) $assignment->term !== (int) $data['term'] || (float) $assignment->max_score !== (float) $data['max_score'])) {
                return back()->withInput()->with('error', School::term((int) $t, $cs->section->gradeLevel->terms).' grades are already submitted – the grading part, period and points can\'t change now.');
            }
        }
        if ($request->boolean('remove_attachment')) {
            $data['attachment_path'] = null;
        }
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('assignments', 'local');
            FilePreview::queue($data['attachment_path']);
        }
        unset($data['attachment'], $data['remove_attachment']);

        DB::transaction(function () use ($assignment, $data, $cs) {
            $assignment->update($data);
            if ($assignment->component) {
                $assessment = Assessment::updateOrCreate(['id' => $assignment->assessment_id], ['class_subject_id' => $cs->id, 'term' => $assignment->term, 'component' => $assignment->component, 'title' => $assignment->title, 'max_score' => $assignment->max_score, 'given_on' => ($assignment->due_at ?? now())->toDateString()]);
                if ($assignment->assessment_id !== $assessment->id) {
                    $assignment->update(['assessment_id' => $assessment->id]);
                    foreach ($assignment->submissions()->whereNotNull('score')->get() as $sub) {
                        Score::updateOrCreate(['assessment_id' => $assessment->id, 'student_id' => $sub->student_id], ['score' => $sub->score]);
                    }
                }
            } elseif ($assignment->assessment_id) {
                Assessment::whereKey($assignment->assessment_id)->delete();
                $assignment->update(['assessment_id' => null]);
            }
        });

        return back()->with('ok', 'Saved.');
    }

    /** Score a student who didn't turn in online (paper work, absent, etc.). */
    public function gradeStudent(Request $request, Assignment $assignment, Student $student)
    {
        $this->onlineOnly();
        $this->own($assignment);
        abort_unless($student->currentEnrollment()?->section_id === $assignment->classSubject->section_id, 404);
        $sub = Submission::firstOrCreate(['assignment_id' => $assignment->id, 'student_id' => $student->id], ['body' => 'Scored by the teacher', 'submitted_at' => now()]);

        return $this->grade($request, $sub);
    }

    public function destroy(Assignment $assignment)
    {
        $this->onlineOnly();
        $this->own($assignment);
        if ($assignment->assessment_id && $assignment->classSubject->isLocked((int) $assignment->term)) {
            return back()->with('error', 'This work is part of grades that were already submitted, so it can\'t be deleted.');
        }
        $class = $assignment->class_subject_id;
        Trash::moveToTrash($assignment, auth()->id());

        return redirect()->route('assignments.class', $class)->with('ok', 'Moved to the trash.')
            ->with('undo', ['type' => 'assignments', 'ids' => [$assignment->id]]);
    }

    public function show(Assignment $assignment)
    {
        $this->onlineOnly();
        $this->own($assignment);

        return view('assignments.show', [
            'a' => $assignment->load('classSubject.subject', 'classSubject.section.gradeLevel'),
            'students' => $assignment->classSubject->section->students()->get(),
            'subs' => $assignment->submissions()->get()->keyBy('student_id'),
        ]);
    }

    public function grade(Request $request, Submission $submission)
    {
        $this->onlineOnly();
        $a = $submission->assignment;
        $this->own($a);
        $data = $request->validate(['score' => 'required|numeric|min:0|max:'.($a->max_score ?? 1000), 'feedback' => 'nullable|max:2000']);
        if ($a->assessment_id && $a->classSubject->isLocked((int) $a->term)) {
            return back()->with('error', 'These grades were already submitted – ask the registrar to return them first.');
        }
        DB::transaction(function () use ($submission, $a, $data) {
            $submission->update($data);
            if ($a->assessment_id) {
                Score::updateOrCreate(['assessment_id' => $a->assessment_id, 'student_id' => $submission->student_id], ['score' => $data['score']]);
            }
        });
        $submission->student->user?->notify(new GeneralNotice('Work graded', $a->title.': '.$data['score'].'/'.$a->max_score, route('portal.class', $a->class_subject_id, false)));
        LiveReports::send($submission->student, $a->title.' ('.$a->classSubject->subject->name.')', $data['score'].'/'.$a->max_score);

        return back()->with('ok', 'Graded'.($a->assessment_id ? ' and saved to the gradebook.' : '.'));
    }

    /** Teacher's default card colour for the class. */
    public function color(Request $request, ClassSubject $class)
    {
        $this->onlineOnly();
        abort_unless($this->classes()->contains('id', $class->id), 403);
        $class->update(['card_color' => $request->validate(['color' => ['required', Rule::in(array_keys(Classwork::COLORS))]])['color']]);

        return back()->with('ok', 'Card colour saved. Students see it unless they picked their own.');
    }

    /**
     * Teacher-designed content (HTML/CSS/JS) as its own page, shown in a sandboxed frame:
     * it can animate and run scripts, but cannot touch the rest of E-Skwela (see SecurityHeaders).
     */
    public function content(Assignment $assignment)
    {
        $this->onlineOnly();
        $u = auth()->user();
        $section = $assignment->classSubject->section_id;
        abort_unless($this->staffMayOpen($assignment)
            || ($u->role === 'student' && $u->student?->currentEnrollment()?->section_id === $section)
            || ($u->role === 'parent' && $u->children()->get()->contains(fn ($c) => $c->currentEnrollment()?->section_id === $section)), 403);
        if ($u->role === Role::STUDENT) {
            ClassCards::ensureVisibleTo($assignment, $u->student);
        }

        $resize = 'const s=()=>parent.postMessage({ssFrame:'.$assignment->id.',h:document.documentElement.scrollHeight},"*");addEventListener("load",s);new ResizeObserver(s).observe(document.documentElement);';
        $code = (string) $assignment->body_html;
        if (preg_match('/<html[\s>]/i', $code)) {
            // A full page was pasted: keep it as is, just add the auto-height script.
            $html = stripos($code, '</body>') !== false ? str_ireplace('</body>', '<script>'.$resize.'</script></body>', $code) : $code.'<script>'.$resize.'</script>';
        } else {
            $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                .'<style>html,body{margin:0;font-family:system-ui,sans-serif;color:#0f172a}body{padding:4px}img,video,iframe{max-width:100%}</style>'
                .($assignment->body_css ? '<style>'.$assignment->body_css.'</style>' : '').'</head><body>'.$code
                .($assignment->body_js ? '<script>'.$assignment->body_js.'</script>' : '').'<script>'.$resize.'</script></body></html>';
        }

        return response($html)->header('Content-Type', 'text/html; charset=utf-8')->header('X-SmartSchool-Sandbox', '1');
    }

    public function attachment(Assignment $assignment)
    {
        $this->mayOpenAttachment($assignment);
        abort_unless($assignment->attachment_path && Storage::disk('local')->exists($assignment->attachment_path), 404);

        return request()->boolean('inline') && preg_match('/\.(jpe?g|png|gif|webp|mp4|webm|mov|pdf)$/i', $assignment->attachment_path)
            ? $this->inline($assignment->attachment_path)
            : Storage::disk('local')->download($assignment->attachment_path);
    }

    public function attachmentPreview(Assignment $assignment)
    {
        $this->mayOpenAttachment($assignment);

        return $this->previewResponse($assignment->attachment_path);
    }

    public function submissionView(Submission $submission)
    {
        $this->own($submission->assignment);
        abort_unless($submission->file_path && Storage::disk('local')->exists($submission->file_path), 404);
        $submission->load('assignment', 'student');

        return view('assignments.submission-file', ['submission' => $submission]);
    }

    public function filePreview(Submission $submission)
    {
        $this->own($submission->assignment);

        return $this->previewResponse($submission->file_path);
    }

    private function mayOpenAttachment(Assignment $assignment): void
    {
        $u = auth()->user();
        $student = $u->role === 'student' ? $u->student : null;
        abort_unless($this->staffMayOpen($assignment) || $student?->currentEnrollment()?->section_id === $assignment->classSubject->section_id
            || ($u->role === 'parent' && $u->children()->get()->contains(fn ($c) => $c->currentEnrollment()?->section_id === $assignment->classSubject->section_id)), 403);
        if ($student) {
            ClassCards::ensureVisibleTo($assignment, $student);
        }
    }

    private function inline(string $path)
    {
        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.addcslashes(basename($path), '"\\').'"',
        ]);
    }

    private function previewResponse(?string $path)
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        if (FilePreview::kind($path) === 'pdf') {
            return $this->inline($path);
        }
        abort_unless(FilePreview::kind($path) === 'office' && Storage::disk('local')->exists(FilePreview::previewPath($path)), 404);

        return Storage::disk('local')->response(FilePreview::previewPath($path), null, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="'.addcslashes(pathinfo($path, PATHINFO_FILENAME), '"\\').'.pdf"',
        ]);
    }

    public function file(Submission $submission)
    {
        $this->own($submission->assignment);
        abort_unless($submission->file_path && Storage::disk('local')->exists($submission->file_path), 404);

        return Storage::disk('local')->download($submission->file_path);
    }
}
