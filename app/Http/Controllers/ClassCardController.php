<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\CardImport;
use App\Models\CardPackage;
use App\Models\Certificate;
use App\Models\ClassSubject;
use App\Models\CourseSection;
use App\Models\Department;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\ClassCards;
use App\Support\Role;
use App\Support\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * Class card building tools for the teacher who owns the class (and admin/registrar):
 * sections and drag-drop order, per-post rules (availability, access code, prerequisites),
 * certificate settings, and export / import packages.
 */
class ClassCardController extends Controller
{
    private function owns(ClassSubject $class): void
    {
        abort_unless(School::allows('classwork'), 404);
        $u = auth()->user();
        abort_unless($u->hasRole(Role::ADMIN, Role::REGISTRAR) || $class->teacher_id === $u->id, 403);
    }

    private function back(ClassSubject $class, string $msg)
    {
        return redirect()->route('assignments.class', [$class, 'tab' => 'outline'])->with('ok', $msg);
    }

    // ------------------------------------------------------------ sections

    public function storeSection(Request $request, ClassSubject $class)
    {
        $this->owns($class);
        $data = $request->validate(['title' => 'required|string|max:150', 'summary' => 'nullable|string|max:1000']);
        $class->courseSections()->create($data + ['position' => (int) $class->courseSections()->max('position') + 1]);

        return $this->back($class, 'Section added.');
    }

    public function updateSection(Request $request, CourseSection $section)
    {
        $this->owns($section->classSubject);
        $data = $request->validate(['title' => 'required|string|max:150', 'summary' => 'nullable|string|max:1000', 'hidden' => 'boolean']);
        $section->update($data + ['hidden' => $request->boolean('hidden')]);

        return $this->back($section->classSubject, 'Section saved.');
    }

    /** Deleting a section keeps its posts; they move to "Not in a section". */
    public function destroySection(CourseSection $section)
    {
        $class = $section->classSubject;
        $this->owns($class);
        Assignment::where('course_section_id', $section->id)->get()->each(fn ($a) => $a->update(['course_section_id' => null]));
        $section->delete();

        return $this->back($class, 'Section removed. Its posts are now under "Not in a section".');
    }

    /** Drag-and-drop (or the move buttons) saves the whole outline at once. */
    public function reorder(Request $request, ClassSubject $class)
    {
        $this->owns($class);
        $layout = json_decode((string) $request->validate(['layout' => 'required|json|max:100000'])['layout'], true);
        abort_unless(is_array($layout), 422);
        ClassCards::reorder($class, $layout);

        return $request->expectsJson() ? response()->json(['ok' => true]) : $this->back($class, 'Order saved.');
    }

    // ------------------------------------------------------------ per-post rules

    public function rules(Assignment $assignment)
    {
        $class = $assignment->classSubject;
        $this->owns($class);

        return view('class-cards.rules', [
            'a' => $assignment->load('prerequisites', 'classSubject.subject', 'classSubject.section'),
            'sections' => $class->courseSections()->get(),
            'others' => $class->assignments()->whereKeyNot($assignment->id)->orderBy('title')->get(['id', 'title', 'type', 'max_score']),
        ]);
    }

    public function saveRules(Request $request, Assignment $assignment)
    {
        $class = $assignment->classSubject;
        $this->owns($class);
        $data = $request->validate([
            'course_section_id' => ['nullable', 'integer', Rule::exists('course_sections', 'id')->where('class_subject_id', $class->id)],
            'available_from' => 'nullable|date',
            'available_until' => 'nullable|date|after:available_from',
            'access_code' => 'nullable|string|min:4|max:40',
            'remove_code' => 'boolean',
            'prerequisites' => 'nullable|array|max:20',
            'prerequisites.*' => 'integer',
            'min_percent' => 'nullable|array',
            'min_percent.*' => 'nullable|integer|min:1|max:100',
        ], ['available_until.after' => 'The closing time must be after the opening time.']);

        $assignment->fill([
            'course_section_id' => $data['course_section_id'] ?? null,
            'available_from' => $data['available_from'] ?? null,
            'available_until' => $data['available_until'] ?? null,
        ]);
        if ($request->boolean('remove_code')) {
            $assignment->access_code = null;
        } elseif (filled($data['access_code'] ?? null)) {
            $assignment->access_code = trim($data['access_code']);
        }
        $assignment->save();
        ClassCards::setPrerequisites($assignment, collect($data['prerequisites'] ?? [])->map(fn ($id) => ['id' => (int) $id, 'min_percent' => $data['min_percent'][$id] ?? null])->all());

        return redirect()->route('class-cards.rules', $assignment)->with('ok', 'Rules saved.');
    }

    // ------------------------------------------------------------ certificates

    public function certificateSettings(Request $request, ClassSubject $class)
    {
        $this->owns($class);
        $data = $request->validate(['enabled' => 'boolean', 'min_percent' => 'nullable|required_if:enabled,1|integer|min:1|max:100']);
        $class->update(['certificate_min_percent' => $request->boolean('enabled') ? (int) $data['min_percent'] : null]);

        return $this->back($class, $request->boolean('enabled') ? 'Certificates are on. Students who finish every graded post with at least '.$data['min_percent'].'% can get one.' : 'Certificates are off for this class.');
    }

    public function certificates(ClassSubject $class)
    {
        $this->owns($class);
        $class->load('subject', 'section');
        $students = $class->section->students()->get();
        $issued = Certificate::where('class_subject_id', $class->id)->get()->keyBy('student_id');

        return view('class-cards.certificates', compact('class', 'students', 'issued'));
    }

    public function revoke(Certificate $certificate)
    {
        $this->owns($certificate->classSubject);
        $certificate->update(['revoked_at' => now(), 'revoked_by' => auth()->id()]);

        return back()->with('ok', 'Certificate '.$certificate->serial.' revoked. The verify page now shows it as not valid.');
    }

    // ------------------------------------------------------------ export / import

    /** Downloads the card as a JSON file and keeps a copy in "My packages". No student data is included. */
    public function export(ClassSubject $class)
    {
        $this->owns($class);
        $payload = ClassCards::export($class);
        $pkg = CardPackage::create(['class_subject_id' => $class->id, 'created_by' => auth()->id(), 'title' => $class->label(), 'item_count' => ClassCards::countItems($payload), 'payload' => $payload]);

        return response()->json($payload, 200, ['Content-Disposition' => 'attachment; filename="'.str($pkg->title)->slug().'.eskwela-card.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /** Asks to copy a package into this class. It is applied only after approval. */
    public function requestImport(Request $request, ClassSubject $class)
    {
        $this->owns($class);
        $request->validate(['file' => 'nullable|file|max:5120|mimetypes:application/json,text/plain|required_without:package_id', 'package_id' => 'nullable|integer']);
        if ($request->hasFile('file')) {
            $payload = json_decode((string) file_get_contents($request->file('file')->getRealPath()), true);
            $pkg = null;
        } else {
            $pkg = CardPackage::whereKey($request->integer('package_id'))->where('created_by', auth()->id())->firstOrFail();
            $payload = $pkg->payload;
        }
        $payload = ClassCards::validatePackage($payload);
        $import = CardImport::create([
            'class_subject_id' => $class->id, 'card_package_id' => $pkg?->id, 'requested_by' => auth()->id(),
            'title' => mb_substr((string) ($payload['title'] ?? 'Imported card'), 0, 150), 'item_count' => ClassCards::countItems($payload), 'payload' => $payload,
        ]);
        $dept = $class->subject?->department_id;
        $reviewers = User::where('is_active', true)->whereKeyNot(auth()->id())
            ->where(fn ($q) => $q->whereIn('role', [Role::PRINCIPAL, Role::DEAN])->when($dept, fn ($w) => $w->orWhereIn('id', Department::whereKey($dept)->select('head_id'))))->get();
        Notification::send($reviewers, new GeneralNotice('Class card import to approve', $import->title.' → '.$class->label(), route('card-imports.index', [], false)));

        return $this->back($class, 'Import sent for approval ('.$import->item_count.' posts). It will appear here once a head, principal or dean approves it.');
    }
}
