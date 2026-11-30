<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\CardImport;
use App\Models\Certificate;
use App\Models\ClassSubject;
use App\Models\CourseSection;
use App\Models\Department;
use App\Models\ItemPrerequisite;
use App\Models\QuizQuestion;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Support\Classwork;
use App\Support\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Class card rules: sections and order, availability windows, prerequisites, access codes,
 * completion certificates, and export/import packages (imports need approval before they are applied).
 */
class ClassCards
{
    public const FORMAT = 'eskwela-card';

    public const MAX_ITEMS = 300;

    public const MAX_QUESTIONS = 200;

    // ------------------------------------------------------------ availability, prerequisites, codes

    /** Why a student can't open this post yet (null = open). $subs: the student's submissions keyed by assignment id. */
    public static function lockReason(Assignment $a, Collection $subs): ?string
    {
        if ($a->available_from && $a->available_from->isFuture()) {
            return 'Opens '.$a->available_from->format('M j, Y').' at '.$a->available_from->format('g:i A');
        }
        foreach ($a->prerequisites as $p) {
            $req = $p->required;
            if (! $req) {
                continue;
            }
            $sub = $subs[$req->id] ?? null;
            if (! $sub) {
                return 'Finish "'.$req->title.'" first';
            }
            if ($p->min_percent) {
                $pct = ($sub->score !== null && $req->max_score) ? $sub->score / $req->max_score * 100 : null;
                if ($pct === null) {
                    return 'Wait for "'.$req->title.'" to be checked';
                }
                if ($pct + 1e-9 < $p->min_percent) {
                    return 'Get at least '.$p->min_percent.'% on "'.$req->title.'" first';
                }
            }
        }

        return null;
    }

    /** The window to turn in / take the quiz has closed. */
    public static function isClosed(Assignment $a): bool
    {
        return $a->available_until !== null && $a->available_until->isPast();
    }

    public static function codeAccepted(Assignment $a): bool
    {
        return ! $a->hasAccessCode() || session()->get('card_code.'.$a->id) === true;
    }

    public static function checkCode(Assignment $a, string $given): bool
    {
        $ok = $a->hasAccessCode() && hash_equals((string) $a->access_code, trim($given));
        if ($ok) {
            session()->put('card_code.'.$a->id, true);
        }

        return $ok;
    }

    /** Hidden section (404), not open yet or prerequisites not met (403 with the reason). */
    public static function ensureVisibleTo(Assignment $a, Student $s): void
    {
        $a->loadMissing('prerequisites.required', 'courseSection');
        abort_if((bool) $a->courseSection?->hidden, 404);
        $subs = Submission::where('student_id', $s->id)->whereIn('assignment_id', $a->prerequisites->pluck('requires_assignment_id'))->get()->keyBy('assignment_id');
        if ($why = self::lockReason($a, $subs)) {
            abort(403, $why.'.');
        }
    }

    /** Server-side gate for students before they turn in or start a quiz. Throws a friendly 403. */
    public static function ensureOpenFor(Assignment $a, Student $s): void
    {
        self::ensureVisibleTo($a, $s);
        if (self::isClosed($a)) {
            abort(403, 'This closed on '.$a->available_until->format('M j, Y g:i A').'.');
        }
        abort_unless(self::codeAccepted($a), 403, 'Enter the access code from your teacher first.');
    }

    /**
     * Rejects prerequisite lists that point outside the class or would make a loop (A needs B, B needs A).
     *
     * @param  array<int, array{id:int, min_percent:?int}>  $reqs
     */
    public static function setPrerequisites(Assignment $a, array $reqs): void
    {
        $ids = collect($reqs)->pluck('id')->map(fn ($v) => (int) $v)->unique()->reject(fn ($id) => $id === $a->id)->values();
        $valid = Assignment::where('class_subject_id', $a->class_subject_id)->whereIn('id', $ids)->pluck('id');
        if ($valid->count() !== $ids->count()) {
            throw ValidationException::withMessages(['prerequisites' => 'Pick posts from this class only.']);
        }
        // Loop check: walk what each chosen post itself requires.
        $edges = ItemPrerequisite::whereIn('assignment_id', Assignment::where('class_subject_id', $a->class_subject_id)->select('id'))
            ->where('assignment_id', '!=', $a->id)->get()->groupBy('assignment_id')->map->pluck('requires_assignment_id');
        $stack = $ids->all();
        $seen = [];
        while ($stack) {
            $n = array_pop($stack);
            if ($n === $a->id) {
                throw ValidationException::withMessages(['prerequisites' => 'That would make a loop – one of those posts already needs this one.']);
            }
            if (isset($seen[$n])) {
                continue;
            }
            $seen[$n] = true;
            foreach ($edges[$n] ?? [] as $next) {
                $stack[] = (int) $next;
            }
        }
        $min = collect($reqs)->mapWithKeys(fn ($r) => [(int) $r['id'] => isset($r['min_percent']) && $r['min_percent'] !== '' ? max(1, min(100, (int) $r['min_percent'])) : null]);
        DB::transaction(function () use ($a, $ids, $min) {
            $a->prerequisites()->whereNotIn('requires_assignment_id', $ids)->get()->each->delete();
            foreach ($ids as $id) {
                $p = ItemPrerequisite::firstOrNew(['assignment_id' => $a->id, 'requires_assignment_id' => $id]);
                $p->min_percent = $min[$id] ?? null;
                $p->save();
            }
        });
    }

    // ------------------------------------------------------------ sections and order

    /**
     * Saves the outline. $layout: [['section' => id|null, 'items' => [assignment ids…]], …] in display order.
     * Every id must belong to this class; anything not mentioned keeps its place.
     */
    public static function reorder(ClassSubject $class, array $layout): void
    {
        $sectionIds = $class->courseSections()->pluck('id')->all();
        $itemIds = $class->assignments()->pluck('id')->all();
        DB::transaction(function () use ($layout, $sectionIds, $itemIds) {
            $sPos = 0;
            foreach ($layout as $group) {
                $sid = isset($group['section']) && $group['section'] !== null && $group['section'] !== '' ? (int) $group['section'] : null;
                if ($sid !== null && ! in_array($sid, $sectionIds, true)) {
                    throw ValidationException::withMessages(['layout' => 'A section in the list is not part of this class.']);
                }
                if ($sid !== null) {
                    CourseSection::whereKey($sid)->first()?->update(['position' => $sPos++]);
                }
                foreach (array_values((array) ($group['items'] ?? [])) as $i => $id) {
                    $id = (int) $id;
                    if (! in_array($id, $itemIds, true)) {
                        throw ValidationException::withMessages(['layout' => 'A post in the list is not part of this class.']);
                    }
                    $a = Assignment::find($id);
                    $a->fill(['course_section_id' => $sid, 'position' => $i]);
                    if ($a->isDirty()) {
                        $a->save();
                    }
                }
            }
        });
    }

    /** Sections (in order) with their items for one class. Loose posts go under a null key. */
    public static function outline(ClassSubject $class, Collection $posts): Collection
    {
        $sections = $class->courseSections()->get();
        $bySection = $posts->sortBy([['position', 'asc'], ['id', 'asc']])->groupBy(fn ($p) => $p->course_section_id ?? 0);

        return $sections->map(fn ($s) => ['section' => $s, 'items' => $bySection[$s->id] ?? collect()])
            ->push(['section' => null, 'items' => $bySection[0] ?? collect()]);
    }

    // ------------------------------------------------------------ certificates

    /** Progress toward the certificate: graded posts done and the overall percent. */
    public static function progress(ClassSubject $class, Student $s): array
    {
        $work = $class->assignments()->whereIn('type', collect(Classwork::TYPES)->filter(fn ($t) => $t[3])->keys())
            ->where(fn ($q) => $q->whereNull('course_section_id')->orWhereHas('courseSection', fn ($c) => $c->where('hidden', false)))
            ->get(['id', 'max_score']);
        $subs = Submission::where('student_id', $s->id)->whereIn('assignment_id', $work->pluck('id'))->whereNotNull('score')->get(['assignment_id', 'score'])->keyBy('assignment_id');
        $max = $work->whereIn('id', $subs->keys())->sum('max_score');
        $pct = $max > 0 ? round($subs->sum('score') / $max * 100, 2) : 0.0;
        $min = $class->certificate_min_percent;

        return [
            'total' => $work->count(), 'done' => $subs->count(), 'percent' => $pct, 'min' => $min,
            'eligible' => $min !== null && $work->count() > 0 && $subs->count() === $work->count() && $pct + 1e-9 >= $min,
        ];
    }

    /** Issues (or returns the existing) certificate when the student qualifies. */
    public static function issue(ClassSubject $class, Student $s): ?Certificate
    {
        $existing = Certificate::where('class_subject_id', $class->id)->where('student_id', $s->id)->first();
        if ($existing) {
            return $existing->isValid() ? $existing : null;
        }
        $p = self::progress($class, $s);
        if (! $p['eligible']) {
            return null;
        }
        do {
            $serial = 'EC-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
        } while (Certificate::where('serial', $serial)->exists());

        return Certificate::create(['class_subject_id' => $class->id, 'student_id' => $s->id, 'serial' => $serial, 'percent' => $p['percent'], 'issued_at' => now()]);
    }

    /** Public verify page: first name and last initial only (the holder is usually a minor). */
    public static function publicName(Student $s): string
    {
        return trim($s->first_name.' '.mb_substr((string) $s->last_name, 0, 1).'.');
    }

    // ------------------------------------------------------------ export / import

    public static function export(ClassSubject $class): array
    {
        $class->loadMissing('subject');
        $posts = $class->assignments()->with('questions', 'prerequisites')->get();
        $key = fn ($id) => 'p'.$id;
        $item = fn (Assignment $a) => [
            'key' => $key($a->id), 'type' => $a->type, 'title' => $a->title, 'instructions' => $a->instructions,
            'max_score' => $a->max_score, 'body_html' => $a->body_html,
            'time_limit' => $a->time_limit, 'attempts_allowed' => $a->attempts_allowed, 'attempt_grading' => $a->attempt_grading, 'attempt_cooldown' => $a->attempt_cooldown,
            'shuffle_questions' => (bool) $a->shuffle_questions, 'shuffle_answers' => (bool) $a->shuffle_answers, 'show_results' => $a->show_results,
            'questions' => $a->questions->map(fn ($q) => ['type' => $q->type, 'title' => $q->title, 'text' => $q->text, 'data' => $q->data, 'points' => $q->points, 'feedback' => $q->feedback])->values()->all(),
            'prerequisites' => $a->prerequisites->map(fn ($p) => ['key' => $key($p->requires_assignment_id), 'min_percent' => $p->min_percent])->values()->all(),
        ];

        return [
            'format' => self::FORMAT, 'version' => 1, 'exported_at' => now()->toIso8601String(),
            'title' => $class->subject->name, 'subject_code' => $class->subject->code ?? null,
            'sections' => self::outline($class, $posts)->map(fn ($g) => [
                'title' => $g['section']?->title, 'summary' => $g['section']?->summary, 'hidden' => (bool) $g['section']?->hidden,
                'items' => $g['items']->map($item)->values()->all(),
            ])->filter(fn ($s) => $s['title'] !== null || $s['items'] !== [])->values()->all(),
        ];
    }

    public static function countItems(array $payload): int
    {
        return collect($payload['sections'] ?? [])->sum(fn ($s) => count($s['items'] ?? []));
    }

    /** Checks a package before it is stored. Returns the cleaned payload. */
    public static function validatePackage(mixed $payload): array
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['package' => $m]);
        if (! is_array($payload) || ($payload['format'] ?? null) !== self::FORMAT || ! is_array($payload['sections'] ?? null)) {
            $fail('This is not an E-Skwela class card file.');
        }
        $count = self::countItems($payload);
        if ($count === 0) {
            $fail('The file has no posts.');
        }
        if ($count > self::MAX_ITEMS) {
            $fail('Too many posts in one file (most is '.self::MAX_ITEMS.').');
        }
        $v = validator($payload, [
            'title' => 'nullable|string|max:150',
            'sections' => 'array|max:100',
            'sections.*.title' => 'nullable|string|max:150', 'sections.*.summary' => 'nullable|string|max:1000', 'sections.*.hidden' => 'nullable|boolean',
            'sections.*.items' => 'array',
            'sections.*.items.*.key' => 'required|string|max:40',
            'sections.*.items.*.type' => 'required|in:'.implode(',', array_keys(Classwork::TYPES)),
            'sections.*.items.*.title' => 'required|string|max:150',
            'sections.*.items.*.instructions' => 'nullable|string|max:10000',
            'sections.*.items.*.max_score' => 'nullable|numeric|min:1|max:1000',
            'sections.*.items.*.body_html' => 'nullable|string|max:200000',
            'sections.*.items.*.time_limit' => 'nullable|integer|min:1|max:600',
            'sections.*.items.*.attempts_allowed' => 'nullable|integer|min:0|max:20',
            'sections.*.items.*.attempt_grading' => 'nullable|in:'.implode(',', array_keys(Assignment::ATTEMPT_GRADING)),
            'sections.*.items.*.attempt_cooldown' => 'nullable|integer|min:1|max:10080',
            'sections.*.items.*.show_results' => 'nullable|in:after_submit,after_due,never',
            'sections.*.items.*.questions' => 'nullable|array|max:'.self::MAX_QUESTIONS,
            'sections.*.items.*.questions.*.type' => 'required|in:'.implode(',', array_keys(QuizQuestion::TYPES)),
            'sections.*.items.*.questions.*.text' => 'required|string|max:5000',
            'sections.*.items.*.questions.*.title' => 'nullable|string|max:255',
            'sections.*.items.*.questions.*.points' => 'required|numeric|min:0|max:100',
            'sections.*.items.*.questions.*.data' => 'nullable|array',
            'sections.*.items.*.questions.*.feedback' => 'nullable|string|max:2000',
            'sections.*.items.*.prerequisites' => 'nullable|array|max:20',
            'sections.*.items.*.prerequisites.*.key' => 'required|string|max:40',
            'sections.*.items.*.prerequisites.*.min_percent' => 'nullable|integer|min:1|max:100',
        ]);
        if ($v->fails()) {
            $fail('The file has a problem: '.$v->errors()->first());
        }

        return $v->validated() + ['format' => self::FORMAT, 'version' => 1];
    }

    /** Copies an approved package into the class. Posts arrive unscheduled and not counted toward grades. */
    public static function apply(CardImport $import): int
    {
        $class = $import->classSubject;
        $payload = $import->payload;

        return DB::transaction(function () use ($class, $payload) {
            $start = (int) $class->courseSections()->max('position') + 1;
            $map = [];
            $pending = [];
            foreach ($payload['sections'] as $si => $sec) {
                $section = filled($sec['title'] ?? null)
                    ? CourseSection::create(['class_subject_id' => $class->id, 'title' => $sec['title'], 'summary' => $sec['summary'] ?? null, 'hidden' => (bool) ($sec['hidden'] ?? false), 'position' => $start + $si])
                    : null;
                foreach ($sec['items'] ?? [] as $i => $it) {
                    $graded = Classwork::gradable($it['type']);
                    $a = Assignment::create([
                        'class_subject_id' => $class->id, 'course_section_id' => $section?->id, 'position' => $i,
                        'type' => $it['type'], 'title' => $it['title'], 'instructions' => $it['instructions'] ?? null, 'body_html' => $it['body_html'] ?? null,
                        'max_score' => $graded ? ($it['max_score'] ?? 100) : null,
                        'time_limit' => $it['time_limit'] ?? null, 'attempts_allowed' => $it['attempts_allowed'] ?? 1,
                        'attempt_grading' => $it['attempt_grading'] ?? 'highest', 'attempt_cooldown' => $it['attempt_cooldown'] ?? null,
                        'shuffle_questions' => (bool) ($it['shuffle_questions'] ?? false), 'shuffle_answers' => (bool) ($it['shuffle_answers'] ?? false),
                        'show_results' => $it['show_results'] ?? 'after_submit',
                    ]);
                    foreach (array_values($it['questions'] ?? []) as $qi => $q) {
                        $a->questions()->create(['position' => $qi, 'type' => $q['type'], 'title' => $q['title'] ?? null, 'text' => $q['text'], 'data' => $q['data'] ?? [], 'points' => $q['points'], 'feedback' => $q['feedback'] ?? null]);
                    }
                    $map[$it['key']] = $a->id;
                    foreach ($it['prerequisites'] ?? [] as $p) {
                        $pending[] = [$a->id, $p['key'], $p['min_percent'] ?? null];
                    }
                }
            }
            foreach ($pending as [$id, $key, $min]) {
                if (isset($map[$key]) && $map[$key] !== $id) {
                    ItemPrerequisite::firstOrCreate(['assignment_id' => $id, 'requires_assignment_id' => $map[$key]], ['min_percent' => $min]);
                }
            }

            return count($map);
        });
    }

    /** Admin, principal, dean, or the head of the subject's department; never the person who asked (except an admin). */
    public static function canReviewImport(User $u, CardImport $i): bool
    {
        if ($i->status !== 'pending') {
            return false;
        }
        if ($u->isAdmin()) {
            return true;
        }
        if ($u->id === $i->requested_by) {
            return false;
        }
        if ($u->hasRole(Role::PRINCIPAL, Role::DEAN)) {
            return true;
        }
        $dept = $i->classSubject?->subject?->department_id;

        return $dept && Department::whereKey($dept)->where('head_id', $u->id)->exists();
    }

    /** Imports this person can act on now. */
    public static function pendingImportsFor(User $u)
    {
        $q = CardImport::where('status', 'pending');
        if ($u->isAdmin()) {
            return $q;
        }
        $q->where(fn ($w) => $w->whereNull('requested_by')->orWhere('requested_by', '!=', $u->id));
        if ($u->hasRole(Role::PRINCIPAL, Role::DEAN)) {
            return $q;
        }
        $depts = Department::where('head_id', $u->id)->pluck('id');

        return $q->whereHas('classSubject.subject', fn ($s) => $s->whereIn('department_id', $depts));
    }
}
