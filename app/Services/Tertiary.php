<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Curriculum;
use App\Models\Enlistment;
use App\Models\Enrollment;
use App\Models\FeeItem;
use App\Models\Setting;
use App\Support\GradeScale;
use App\Support\School;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** College rules: terms, unit totals, prerequisites, per-unit tuition and unit-weighted GWA. */
class Tertiary
{
    public const SUMMER = 9;

    public const TERM_SYSTEMS = ['semester' => ['Semester', 2], 'trimester' => ['Trimester', 3], 'quarter' => ['Quarter', 4]];

    public static function enabled(): bool
    {
        return School::offers('tertiary');
    }

    public static function termSystem(): string
    {
        $s = (string) Setting::get('college_term_system');

        return isset(self::TERM_SYSTEMS[$s]) ? $s : 'semester';
    }

    public static function hasSummer(): bool
    {
        return Setting::get('college_summer') === '1';
    }

    /** @return array<int, string> term number => label, e.g. [1 => '1st Semester', 2 => '2nd Semester', 9 => 'Summer'] */
    public static function terms(): array
    {
        [$name, $n] = self::TERM_SYSTEMS[self::termSystem()];
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $out[$i] = self::ordinal($i).' '.$name;
        }
        if (self::hasSummer()) {
            $out[self::SUMMER] = 'Summer';
        }

        return $out;
    }

    public static function termLabel(int $term): string
    {
        return self::terms()[$term] ?? ($term === self::SUMMER ? 'Summer' : 'Term '.$term);
    }

    public static function ordinal(int $n): string
    {
        return $n.(in_array($n % 100, [11, 12, 13], true) ? 'th' : ([1 => 'st', 2 => 'nd', 3 => 'rd'][$n % 10] ?? 'th'));
    }

    /** @param  iterable<Course>  $courses  @return array{lecture: float, lab: float, total: float, hours: float} */
    public static function unitTotals(iterable $courses): array
    {
        $lec = $lab = $hrs = 0.0;
        foreach ($courses as $c) {
            $lec += $c->lecture_units;
            $lab += $c->lab_units;
            $hrs += $c->contact_hours;
        }

        return ['lecture' => round($lec, 1), 'lab' => round($lab, 1), 'total' => round($lec + $lab, 1), 'hours' => round($hrs, 1)];
    }

    /**
     * Units per year/term for a curriculum, for the common courses plus an optional major and minor block.
     *
     * @return array<string, float> "year-term" => total units
     */
    public static function termTotals(Curriculum $c, ?int $majorId = null, ?int $minorId = null): array
    {
        $items = $c->items()->with('course')->get()
            ->filter(fn ($i) => $i->program_major_id === null || in_array($i->program_major_id, array_filter([$majorId, $minorId]), true));
        $out = [];
        foreach ($items->groupBy(fn ($i) => $i->year_level.'-'.$i->term) as $k => $g) {
            $out[$k] = self::unitTotals($g->pluck('course'))['total'];
        }
        ksort($out);

        return $out;
    }

    /** Has the student passed this course in any enrollment? */
    public static function passedCourseIds(int $studentId): array
    {
        return Enlistment::query()->join('enrollments', 'enrollments.id', '=', 'enlistments.enrollment_id')
            ->where('enrollments.student_id', $studentId)->whereNull('enlistments.grade_code')->whereNotNull('enlistments.grade')
            ->get(['enlistments.course_id', 'enlistments.grade', 'enrollments.grade_level_id'])
            ->filter(fn ($r) => GradeScale::passed((float) $r->grade, $r->grade_level_id))
            ->pluck('course_id')->unique()->values()->all();
    }

    /**
     * Prerequisites must already be passed; co-requisites must be passed or taken in the same term.
     *
     * @return list<string> human-readable problems (empty = may enlist)
     */
    public static function requisiteProblems(Enrollment $e, Course $course, int $term): array
    {
        $passed = self::passedCourseIds($e->student_id);
        $sameTerm = $e->enlistments()->where('term', $term)->pluck('course_id')->all();
        $out = [];
        foreach ($course->requisites as $r) {
            if (in_array($r->id, $passed, true)) {
                continue;
            }
            if ($r->pivot->kind === 'co' && in_array($r->id, $sameTerm, true)) {
                continue;
            }
            $out[] = $r->pivot->kind === 'co'
                ? $r->code.' must be passed or taken in the same term (co-requisite).'
                : $r->code.' must be passed first (prerequisite).';
        }

        return $out;
    }

    public static function enlist(Enrollment $e, Course $course, int $term): Enlistment
    {
        if (! array_key_exists($term, self::terms())) {
            throw ValidationException::withMessages(['term' => 'Choose a term from the list.']);
        }
        if ($problems = self::requisiteProblems($e, $course, $term)) {
            throw ValidationException::withMessages(['course_id' => implode(' ', $problems)]);
        }

        return Enlistment::firstOrCreate(['enrollment_id' => $e->id, 'course_id' => $course->id, 'term' => $term]);
    }

    public static function perUnit(): bool
    {
        return self::enabled() && Setting::get('tuition_per_unit') === '1';
    }

    /** @return array{0: float, 1: float} lecture and lab rate per unit (the program's own, else the school's). */
    public static function rates(Enrollment $e): array
    {
        $p = $e->program;

        return [
            (float) ($p?->lecture_rate ?? Setting::get('tuition_lecture_rate')),
            (float) ($p?->lab_rate ?? Setting::get('tuition_lab_rate')),
        ];
    }

    /**
     * Tuition fee lines from enlisted units, one per term (unsaved FeeItem rows for Billing::assess),
     * or null when this enrollment is not billed per unit.
     *
     * @return Collection<int, FeeItem>|null
     */
    public static function unitTuitionFees(Enrollment $e): ?Collection
    {
        if (! self::perUnit() || ! $e->program_id) {
            return null;
        }
        [$lecRate, $labRate] = self::rates($e);
        $lines = collect();
        foreach ($e->enlistments()->with('course')->get()->groupBy('term')->sortKeys() as $term => $rows) {
            $u = self::unitTotals($rows->pluck('course'));
            $cents = (int) round($u['lecture'] * $lecRate * 100) + (int) round($u['lab'] * $labRate * 100);
            if ($cents <= 0) {
                continue;
            }
            $lines->push(new FeeItem([
                'name' => 'Tuition, '.self::termLabel((int) $term).': '.self::num($u['lecture']).' lecture × '.Billing::peso($lecRate)
                    .($u['lab'] > 0 ? ' + '.self::num($u['lab']).' lab × '.Billing::peso($labRate) : ''),
                'category' => 'tuition', 'amount' => $cents / 100,
            ]));
        }

        return $lines;
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }

    /** A 0-100 grade as a 1.00-5.00 point: from the level's scale when it is a point scale, else the college preset. */
    public static function point(float $grade, ?int $levelId = null): float
    {
        $l = GradeScale::label($grade, $levelId);
        if (is_numeric($l) && (float) $l >= 1 && (float) $l <= 5) {
            return (float) $l;
        }
        foreach (GradeScale::preset('college') as $r) {
            if ($grade >= $r['min']) {
                return (float) $r['label'];
            }
        }

        return 5.0;
    }

    /**
     * General weighted average: sum(point × units) / sum(units) over credited courses with a final grade.
     * Non-credited courses (NSTP, PE as configured) and INC/DRP/W are left out.
     *
     * @param  iterable<Enlistment>  $enlistments  (with course and enrollment loaded)
     */
    public static function gwa(iterable $enlistments): ?float
    {
        $sum = $units = 0.0;
        foreach ($enlistments as $x) {
            if (! $x->course->credited || $x->grade_code !== null || $x->grade === null) {
                continue;
            }
            $u = $x->course->units();
            $sum += self::point($x->grade, $x->enrollment?->grade_level_id) * $u;
            $units += $u;
        }

        return $units > 0 ? round($sum / $units, 4) : null;
    }
}
