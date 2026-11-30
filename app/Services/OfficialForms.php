<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClassSubject;
use App\Models\FormDefinition;
use App\Models\GeneratedForm;
use App\Models\LearnerMeasurement;
use App\Models\Section;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\Forms\Ecr;
use App\Services\Forms\Sf1;
use App\Services\Forms\Sf2;
use App\Services\Forms\Sf3;
use App\Services\Forms\Sf5;
use App\Services\Forms\Sf8;
use App\Services\Forms\Sf9;
use App\Services\Forms\Workbooks;
use App\Support\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Phase 11a: official DepEd forms filled from the records teachers already keep. */
class OfficialForms
{
    /** Section forms are the adviser's job. */
    public static function isAdviser(User $u, Section $section): bool
    {
        return $section->adviser_id !== null && (int) $section->adviser_id === (int) $u->id;
    }

    /** The forms page opens for the section's adviser and for teachers of a class in it. */
    public static function canOpen(User $u, Section $section): bool
    {
        return self::isAdviser($u, $section)
            || ClassSubject::where('section_id', $section->id)->where('teacher_id', $u->id)->exists();
    }

    /** The school head (principal), department heads by role, the dean and the admin review submitted forms. */
    public static function canReview(User $u): bool
    {
        return $u->hasRole(Role::ADMIN, Role::PRINCIPAL, Role::HEAD, Role::DEAN);
    }

    public static function canUse(User $u, GeneratedForm $form): bool
    {
        if (self::canReview($u) && $form->status !== 'draft') {
            return true;
        }
        if ($form->class_subject_id) {
            return (int) $form->classSubject?->teacher_id === (int) $u->id;
        }

        return $form->section && self::isAdviser($u, $form->section);
    }

    public static function definitions(): Collection
    {
        return FormDefinition::where('active', true)->where('area', 'teacher')->where('scope', 'section')->orderBy('id')->get();
    }

    /** Forms a subject teacher makes for one class (E-Class Record). */
    public static function classDefinitions(): Collection
    {
        return FormDefinition::where('active', true)->where('area', 'teacher')->where('scope', 'class')->orderBy('id')->get();
    }

    /** Valid period values for a form in this section's school year. */
    public static function periods(FormDefinition $def, Section $section): array
    {
        $section->loadMissing('gradeLevel', 'schoolYear');

        return match ($def->period_type) {
            'month' => self::months($section),
            'term' => collect(range(1, $section->gradeLevel?->terms ?: 4))->mapWithKeys(fn ($t) => ['term-'.$t => 'Term '.$t])->all(),
            'checkpoint' => LearnerMeasurement::CHECKPOINTS,
            default => ['year' => 'Whole year'],
        };
    }

    private static function months(Section $section): array
    {
        $sy = $section->schoolYear;
        $from = $sy?->starts_on ? Carbon::parse($sy->starts_on)->startOfMonth() : now()->startOfMonth()->subMonths(2);
        $to = $sy?->ends_on ? Carbon::parse($sy->ends_on)->startOfMonth() : now()->startOfMonth();
        $to = $to->min(now()->startOfMonth());
        $out = [];
        for ($m = $from->copy(); $m <= $to; $m->addMonth()) {
            $out[$m->format('Y-m')] = $m->format('F Y');
        }

        return $out ?: [now()->format('Y-m') => now()->format('F Y')];
    }

    public static function generate(string $code, Section $section, string $period, User $by): GeneratedForm
    {
        $def = FormDefinition::where('code', $code)->where('active', true)->firstOrFail();
        if (! array_key_exists($period, self::periods($def, $section))) {
            throw ValidationException::withMessages(['period' => 'Choose a period from the list.']);
        }
        $section->loadMissing('gradeLevel', 'schoolYear');
        self::ensureNotLocked($def, $period, $section->id, null);

        $bytes = match ($code) {
            'sf2' => Workbooks::toString(Sf2::fill($section, $period)),
            'sf9' => Workbooks::toString(Sf9::fill($section)),
            'sf5' => Workbooks::toString(Sf5::fill($section)),
            'sf8' => Workbooks::toString(Sf8::fill($section, $period)),
            'sf1' => Sf1::render($section),
            'sf3' => Sf3::render($section),
            default => throw ValidationException::withMessages(['form' => 'This form is not available yet.']),
        };

        return self::store($def, $bytes, $period, $section, null, $by);
    }

    /** E-Class Record for one class and term, made by the class's teacher. */
    public static function generateForClass(string $code, ClassSubject $cs, string $period, User $by): GeneratedForm
    {
        $def = FormDefinition::where('code', $code)->where('scope', 'class')->where('active', true)->firstOrFail();
        $cs->loadMissing('section.gradeLevel', 'section.schoolYear');
        if (! array_key_exists($period, self::periods($def, $cs->section))) {
            throw ValidationException::withMessages(['period' => 'Choose a period from the list.']);
        }
        self::ensureNotLocked($def, $period, $cs->section_id, $cs->id);
        $bytes = Workbooks::toString(Ecr::fill($cs, (int) substr($period, 5)));

        return self::store($def, $bytes, $period, $cs->section, $cs, $by);
    }

    private static function store(FormDefinition $def, string $bytes, string $period, Section $section, ?ClassSubject $cs, User $by): GeneratedForm
    {
        $path = sprintf('generated-forms/%d/%s-%s-%s.%s', $section->id, $def->code, $period, Str::lower(Str::random(8)), $def->format);
        Storage::disk('local')->put($path, $bytes);

        $form = GeneratedForm::create([
            'form_definition_id' => $def->id, 'form_version_id' => $def->currentVersion()?->id,
            'section_id' => $section->id, 'class_subject_id' => $cs?->id, 'school_year_id' => $section->school_year_id, 'period' => $period,
            'status' => 'draft', 'file_path' => $path, 'checksum' => hash('sha256', $bytes), 'generated_by' => $by->id,
        ]);
        AuditLog::record('generated', $form, [], ['form' => $def->code, 'section_id' => $section->id, 'class_subject_id' => $cs?->id, 'period' => $period],
            'Generated '.strtoupper($def->code).' for '.$section->label());

        return $form;
    }

    /** An approved form is locked: no new copy for the same period until the school head unlocks it. */
    private static function ensureNotLocked(FormDefinition $def, string $period, int $sectionId, ?int $classId): void
    {
        $locked = GeneratedForm::where('form_definition_id', $def->id)->where('section_id', $sectionId)->where('period', $period)
            ->where('class_subject_id', $classId)->whereNotNull('locked_at')->exists();
        if ($locked) {
            throw ValidationException::withMessages(['form' => 'This form was approved and is locked. Ask the school head to unlock it first.']);
        }
    }

    public static function submit(GeneratedForm $form): void
    {
        if (! in_array($form->status, ['draft', 'returned'], true)) {
            throw ValidationException::withMessages(['status' => 'This form was already submitted.']);
        }
        $form->update(['status' => 'submitted', 'submitted_at' => now()]);
    }

    /** Approve (and lock) or return a submitted form with a comment. */
    public static function review(GeneratedForm $form, string $action, ?string $comment, User $by): void
    {
        if ($form->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => 'Only submitted forms can be reviewed.']);
        }
        if ($action === 'return' && trim((string) $comment) === '') {
            throw ValidationException::withMessages(['remarks' => 'Write a comment so the adviser knows what to fix.']);
        }
        $approve = $action === 'approve';
        $form->update([
            'status' => $approve ? 'approved' : 'returned', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_comment' => $comment,
            'approved_by' => $approve ? $by->id : null, 'approved_at' => $approve ? now() : null, 'locked_at' => $approve ? now() : null,
        ]);
        $form->loadMissing('definition', 'section');
        $form->generator?->notify(new GeneralNotice(
            $approve ? 'Form approved' : 'Form returned for correction',
            $form->definition->name.' · '.$form->section?->label().' · '.$form->periodLabel().($comment ? ': '.$comment : ''),
            route('forms.index', $form->section_id, false)));
    }

    /** Reopen an approved form; the reason is kept in the audit log. */
    public static function unlock(GeneratedForm $form, string $reason, User $by): void
    {
        if (! $form->locked_at) {
            throw ValidationException::withMessages(['status' => 'This form is not locked.']);
        }
        $form->update(['locked_at' => null, 'status' => 'returned', 'review_comment' => 'Unlocked: '.$reason, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
        AuditLog::record('unlocked', $form, ['status' => 'approved'], ['status' => 'returned', 'reason' => $reason],
            'Unlocked '.strtoupper((string) $form->definition?->code).': '.$reason);
    }

    /** Forms still to submit for the teacher's advisory sections: last month's SF2 and the SF1 register. */
    public static function dueFor(User $u, ?int $schoolYearId): Collection
    {
        $sections = Section::with('gradeLevel')->where('adviser_id', $u->id)->where('school_year_id', $schoolYearId)->get();
        if ($sections->isEmpty()) {
            return collect();
        }
        $defs = FormDefinition::whereIn('code', ['sf1', 'sf2'])->where('active', true)->pluck('id', 'code');
        $month = now()->subMonth()->format('Y-m');
        $done = GeneratedForm::whereIn('section_id', $sections->pluck('id'))->whereIn('status', ['submitted', 'approved'])
            ->get(['section_id', 'form_definition_id', 'period'])
            ->map(fn ($f) => $f->section_id.':'.$f->form_definition_id.':'.$f->period)->flip();
        $due = collect();
        foreach ($sections as $s) {
            if (isset($defs['sf1']) && ! isset($done[$s->id.':'.$defs['sf1'].':year'])) {
                $due->push(['section' => $s, 'code' => 'sf1', 'label' => 'SF1 School Register', 'period' => 'year']);
            }
            if (isset($defs['sf2']) && ! isset($done[$s->id.':'.$defs['sf2'].':'.$month])) {
                $due->push(['section' => $s, 'code' => 'sf2', 'label' => 'SF2 Daily Attendance – '.now()->subMonth()->format('F Y'), 'period' => $month]);
            }
        }

        return $due;
    }
}
