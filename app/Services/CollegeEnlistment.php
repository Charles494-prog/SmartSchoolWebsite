<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CurriculumCourse;
use App\Models\Enlistment;
use App\Models\Enrollment;
use App\Models\Program;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enlisting a college student in a class: program mode (block / self / mixed), enlistment window, unit limits,
 * elective groups, requisites, schedule conflicts, seats, wait-list and approvals.
 * Staff may enlist outside the window and above the unit limit (overload); students enlisting themselves may not.
 */
class CollegeEnlistment
{
    /** Two offerings clash when they share a day and their times overlap. */
    public static function clashes(CourseOffering $a, CourseOffering $b): bool
    {
        if (! $a->days || ! $b->days || ! $a->starts_at || ! $b->starts_at || ! $a->ends_at || ! $b->ends_at) {
            return false;
        }
        if (! array_intersect(str_split($a->days), str_split($b->days))) {
            return false;
        }

        return $a->starts_at < $b->ends_at && $b->starts_at < $a->ends_at;
    }

    private static function fail(string $key, array $replace = []): never
    {
        throw ValidationException::withMessages(['course_offering_id' => __('college.'.$key, $replace)]);
    }

    /** May the student enlist on their own now, and in which way? Throws with a plain reason when not. */
    public static function checkSelf(Enrollment $e, bool $block): void
    {
        $p = $e->program;
        if (! $p) {
            self::fail('no_program_self');
        }
        $mode = $p->enlistment_mode ?: 'block';
        if ($block && $mode === 'self') {
            self::fail('mode_self_only');
        }
        if (! $block && $mode === 'block') {
            self::fail('mode_block_only');
        }
        if (! $p->windowOpen()) {
            self::fail('window_closed');
        }
    }

    /** Units already taken (any status) in the term, leaving out one course. */
    public static function termUnits(Enrollment $e, int $term, ?int $exceptCourseId = null): float
    {
        $courses = Course::whereIn('id', $e->enlistments()->where('term', $term)->when($exceptCourseId, fn ($q) => $q->where('course_id', '!=', $exceptCourseId))->pluck('course_id'))->get();

        return Tertiary::unitTotals($courses)['total'];
    }

    /** The elective group this course belongs to in the student's curriculum, with a reason when the group is already full. */
    public static function electiveProblem(Enrollment $e, Course $course): ?string
    {
        if (! $e->curriculum_id) {
            return null;
        }
        $item = CurriculumCourse::with('electiveGroup')->where('curriculum_id', $e->curriculum_id)->where('course_id', $course->id)->whereNotNull('elective_group_id')->first();
        $g = $item?->electiveGroup;
        if (! $g) {
            return null;
        }
        $members = CurriculumCourse::where('elective_group_id', $g->id)->where('course_id', '!=', $course->id)->pluck('course_id');
        $taken = Enlistment::whereIn('course_id', $members)->whereHas('enrollment', fn ($q) => $q->where('student_id', $e->student_id))
            ->where(fn ($q) => $q->whereNull('grade_code')->orWhere('grade_code', 'INC'))->distinct()->count('course_id');

        return $taken >= $g->pick ? __('college.elective_full', ['group' => $g->name, 'n' => $g->pick]) : null;
    }

    public static function enlist(Enrollment $e, CourseOffering $o, bool $self = false): Enlistment
    {
        $o->loadMissing('course.requisites');
        if (! array_key_exists($o->term, Tertiary::terms())) {
            self::fail('course_mismatch');
        }
        if ($o->school_year_id && $e->school_year_id && $o->school_year_id !== $e->school_year_id) {
            self::fail('other_year');
        }
        if ($self) {
            $max = $e->program?->maxUnits();
            $units = self::termUnits($e, $o->term, $o->course_id) + $o->course->lecture_units + $o->course->lab_units;
            if ($max !== null && $units > $max) {
                self::fail('over_units', ['max' => rtrim(rtrim(number_format($max, 1), '0'), '.')]);
            }
        }
        if ($problem = self::electiveProblem($e, $o->course)) {
            throw ValidationException::withMessages(['course_offering_id' => $problem]);
        }
        if ($problems = Tertiary::requisiteProblems($e, $o->course, $o->term)) {
            throw ValidationException::withMessages(['course_offering_id' => implode(' ', $problems)]);
        }
        $others = CourseOffering::whereIn('id', $e->enlistments()->where('term', $o->term)->where('course_id', '!=', $o->course_id)->whereNotNull('course_offering_id')->pluck('course_offering_id'))->get();
        foreach ($others as $other) {
            if (self::clashes($o, $other)) {
                self::fail('conflict', ['code' => $other->code]);
            }
        }

        return DB::transaction(function () use ($e, $o) {
            $x = Enlistment::firstOrNew(['enrollment_id' => $e->id, 'course_id' => $o->course_id, 'term' => $o->term]);
            if ($x->exists && $x->course_offering_id === $o->id) {
                return $x;
            }
            $old = $x->exists && $x->holdsSeat() ? $x->offering : null;
            $x->course_offering_id = $o->id;
            $x->status = Seats::take($o) ? self::firstStatus($e) : 'waitlisted';
            $x->approval_step = $x->status === 'pending' ? self::firstStep($e) : null;
            $x->save();
            if ($old) {
                Seats::release($old);
            }

            return $x;
        });
    }

    /** Offerings of one block for a term in the enrollment's school year. @return Collection<int, CourseOffering> */
    public static function blockOfferings(Enrollment $e, string $code, int $term): Collection
    {
        return CourseOffering::with('course.requisites')->where('block_code', $code)->where('term', $term)
            ->where('school_year_id', $e->school_year_id)->where('program_id', $e->program_id)->orderBy('id')->get();
    }

    /**
     * Enlist the student in every class of a block, all or nothing.
     *
     * @return Collection<int, Enlistment>
     */
    public static function enlistBlock(Enrollment $e, string $code, int $term, bool $self = false): Collection
    {
        $offerings = self::blockOfferings($e, trim($code), $term);
        if ($offerings->isEmpty()) {
            self::fail('no_block', ['code' => $code]);
        }
        if ($self) {
            $max = $e->program?->maxUnits();
            $units = Tertiary::unitTotals($offerings->pluck('course'))['total'] + self::termUnits($e, $term) - Tertiary::unitTotals(Course::whereIn('id', $e->enlistments()->where('term', $term)->whereIn('course_id', $offerings->pluck('course_id'))->pluck('course_id'))->get())['total'];
            if ($max !== null && $units > $max) {
                self::fail('over_units', ['max' => rtrim(rtrim(number_format($max, 1), '0'), '.')]);
            }
        }

        return DB::transaction(fn () => $offerings->map(fn ($o) => self::enlist($e, $o, false))->values());
    }

    /** Remove an enlistment; a held seat goes to the next wait-listed student. */
    public static function drop(Enlistment $x): ?Enlistment
    {
        return DB::transaction(function () use ($x) {
            $offering = $x->holdsSeat() ? $x->offering : null;
            $x->delete();

            return $offering ? Seats::release($offering) : null;
        });
    }

    /** Adviser approves first when the program needs both; then the dean. */
    public static function approve(Enlistment $x, int $userId): Enlistment
    {
        if ($x->status !== 'pending') {
            return $x;
        }
        $both = ($x->enrollment?->program?->approval ?? 'none') === 'both';
        if ($both && $x->approval_step === 'adviser') {
            $x->update(['approval_step' => 'dean']);
        } else {
            $x->update(['status' => 'enlisted', 'approval_step' => null, 'approved_by' => $userId, 'approved_at' => now()]);
        }

        return $x;
    }

    /** Below the minimum load? Returns the minimum, or null when fine. */
    public static function underMinimum(Enrollment $e, int $term): ?float
    {
        $min = $e->program?->minUnits();

        return $min !== null && self::termUnits($e, $term) < $min ? $min : null;
    }

    /**
     * Make block sections for a program year and term from the curriculum: one class per common course per block,
     * named like "BSIT 1-A" and sharing that block code.
     *
     * @return int classes created
     */
    public static function generateBlocks(Program $p, int $year, int $term, int $blocks, int $capacity, ?int $schoolYearId): int
    {
        $curriculum = $p->curricula()->where('is_active', true)->first();
        if (! $curriculum) {
            throw ValidationException::withMessages(['program_id' => __('college.no_curriculum')]);
        }
        $courseIds = $curriculum->items()->where('year_level', $year)->where('term', $term)->whereNull('program_major_id')->whereNull('elective_group_id')->pluck('course_id')->unique();
        if ($courseIds->isEmpty()) {
            throw ValidationException::withMessages(['program_id' => __('college.no_curriculum_courses')]);
        }
        $made = 0;
        DB::transaction(function () use ($p, $year, $term, $blocks, $capacity, $schoolYearId, $courseIds, &$made) {
            $existing = CourseOffering::where('program_id', $p->id)->where('year_level', $year)->where('term', $term)->where('school_year_id', $schoolYearId)->whereNotNull('block_code')->pluck('block_code')->unique()->count();
            for ($i = 0; $i < $blocks; $i++) {
                $code = $p->code.' '.$year.'-'.self::letter($existing + $i);
                foreach ($courseIds as $cid) {
                    CourseOffering::create(['course_id' => $cid, 'school_year_id' => $schoolYearId, 'term' => $term, 'code' => $code, 'program_id' => $p->id,
                        'year_level' => $year, 'block_code' => $code, 'capacity' => $capacity]);
                    $made++;
                }
            }
        });

        return $made;
    }

    private static function letter(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private static function firstStatus(Enrollment $e): string
    {
        return ($e->program?->approval ?? 'none') === 'none' ? 'enlisted' : 'pending';
    }

    private static function firstStep(Enrollment $e): string
    {
        return ($e->program?->approval ?? 'none') === 'dean' ? 'dean' : 'adviser';
    }
}
