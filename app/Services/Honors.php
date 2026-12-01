<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\AwardNomination;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Setting;
use App\Support\School;
use Illuminate\Support\Collection;

/**
 * Top achievers and awards for one section or a whole grade level, for one grading period or the year.
 * Students with a failing grade are left out of every public list (kept confidential).
 */
class Honors
{
    /** How many to list: the adviser's choice for their section, else the school's (setup/settings). */
    public static function topN(?Section $section = null, ?int $levelId = null): int
    {
        $own = $section ? Setting::get('honors_top_n_section_'.$section->id) : null;
        $level = $levelId ?? $section?->grade_level_id;
        $levelN = $level ? Setting::get('honors_top_n_level_'.$level) : null;

        return max(3, (int) ($own ?: $levelN ?: Setting::get('honors_top_n') ?: 10));
    }

    /**
     * Do honor titles (With Honors / High / Highest) apply here? The admin decides in setup/settings:
     * every grading period or only the whole year, and for all grade levels or only some (e.g. graduating).
     */
    public static function titlesApply(Section $section, ?int $term): bool
    {
        if (Setting::get('honors_titles_when') === 'year_end' && $term !== null) {
            return false;
        }
        $levels = array_filter(array_map('intval', explode(',', (string) Setting::get('honors_titles_levels'))));

        return $levels === [] || in_array((int) $section->grade_level_id, $levels, true);
    }

    /**
     * Status of each grading period for a set of classes and (optionally) one student's grades. The single source
     * used by every honors screen (journey page, honors lists), so they never disagree.
     *
     *  - finalized:   every subject's period is approved (official; honors may be published)
     *  - complete:    every subject submitted (and graded), waiting for approval (still provisional)
     *  - in_progress: some grades or submissions, not all
     *  - not_started: nothing yet
     *
     * "Year so far" averages the complete/finalized periods; if none are, the periods already partly submitted, else any graded period.
     * It is provisional until every period is finalized, and provisional honors are never published.
     *
     * @param  Collection  $classes  ClassSubjects with 'subject' and 'submissions' loaded
     * @param  array<string, array<int, ?float>>|null  $grades  subject name => [term => grade]; null = section-level (submissions only)
     * @return array{periods: array<int, array{status: string, reason: string, average: ?float, partial: bool}>, year: array{average: ?float, basis: int[], provisional: bool, basis_label: string}}
     */
    public static function progress(Collection $classes, ?array $grades, int $terms): array
    {
        $n = $classes->count();
        $periods = [];
        foreach (range(1, $terms) as $t) {
            $subs = $classes->map(fn ($cs) => $cs->submissions->where('term', $t)->whereIn('status', ['submitted', 'approved'])->pluck('status')->first());
            $approved = $subs->filter(fn ($x) => $x === 'approved')->count();
            $submitted = $subs->filter()->count();
            $vals = $grades === null ? [] : array_values(array_filter(array_map(fn ($g) => $g[$t] ?? null, $grades), fn ($g) => $g !== null));
            $graded = $grades === null ? $submitted : count($vals);
            $avg = $vals === [] ? null : round(array_sum($vals) / count($vals), 2);
            $p = ['n' => $n, 'submitted' => $submitted, 'approved' => $approved, 'graded' => $graded];
            if ($n > 0 && $approved === $n && $graded >= $n) {
                $status = 'finalized';
            } elseif ($n > 0 && $submitted === $n && $graded >= $n) {
                $status = 'complete';
            } elseif ($submitted > 0 || $graded > 0) {
                $status = 'in_progress';
            } else {
                $status = 'not_started';
            }
            $reason = match ($status) {
                'finalized' => __('honors.reason_finalized', $p),
                'complete' => __('honors.reason_complete', $p),
                'in_progress' => $grades !== null && $graded < $n ? __('honors.reason_in_progress_grades', $p) : __('honors.reason_in_progress', $p),
                default => __('honors.reason_not_started'),
            };
            $periods[$t] = ['status' => $status, 'reason' => $reason, 'average' => $avg, 'partial' => $grades !== null && $graded < $n, 'submitted' => $submitted];
        }
        // Best available basis: complete periods, else periods some teacher already submitted, else any graded period.
        $basis = [];
        foreach ([fn ($p) => in_array($p['status'], ['complete', 'finalized'], true), fn ($p) => $p['submitted'] > 0, fn ($p) => true] as $tier) {
            $basis = array_keys(array_filter($periods, fn ($p) => $p['average'] !== null && $tier($p)));
            if ($basis !== []) {
                break;
            }
        }
        $avgs = array_map(fn ($t) => $periods[$t]['average'], $basis);
        $finalAll = collect($periods)->every(fn ($p) => $p['status'] === 'finalized');
        $provisional = ! $finalAll;
        $label = $basis === [] ? __('honors.basis_none') : __($provisional ? 'honors.basis_provisional' : 'honors.basis_final', ['range' => self::range($basis, $terms)]);

        return ['periods' => $periods, 'year' => ['average' => $avgs === [] ? null : round(array_sum($avgs) / count($avgs), 2), 'basis' => $basis, 'provisional' => $provisional, 'basis_label' => $label]];
    }

    /** "Q1–Q2", "Q1, Q3" – short labels for the periods a number is based on. */
    public static function range(array $terms, int $total): string
    {
        $short = fn ($t) => School::term($t, $total);
        sort($terms);
        $contiguous = $terms !== [] && end($terms) - $terms[0] === count($terms) - 1;

        return count($terms) > 1 && $contiguous ? $short($terms[0]).'–'.$short(end($terms)) : implode(', ', array_map($short, $terms));
    }

    /** Is this period (or the whole year when null) official for the section? Only then are honor titles published. */
    public static function isFinal(Section $section, ?int $term): bool
    {
        $classes = $section->classSubjects()->with('subject', 'submissions')->get();
        $terms = $section->gradeLevel?->terms ?: 4;
        $p = self::progress($classes, null, $terms);

        return $term === null ? ! $p['year']['provisional'] : ($p['periods'][$term]['status'] ?? null) === 'finalized';
    }

    /** @param Collection<int, Section> $sections */
    public static function rows(Collection $sections, ?int $term): Collection
    {
        return $sections->flatMap(function ($s) use ($term) {
            // Provisional honors (period not yet approved for every subject) are never published.
            $final = self::isFinal($s, $term);
            $titles = $final && self::titlesApply($s, $term);

            return collect(Grading::rankSection($s, $term))->map(fn ($r) => array_merge($r, ['section' => $s, 'provisional' => ! $final], $titles ? [] : ['honor' => null]));
        });
    }

    /** Ranked list (ties share a rank), passing students only, cut at the configured top N. */
    public static function top(Collection $rows, ?int $n = null): Collection
    {
        $n ??= self::topN();
        $list = $rows->whereNotNull('average')->where('failed', false)->sortByDesc('average')->values();
        $rank = 0;
        $prev = null;
        $out = collect();
        foreach ($list as $i => $r) {
            if ($r['average'] !== $prev) {
                $rank = $i + 1;
                $prev = $r['average'];
            }
            if ($rank > $n) {
                break;
            }
            $out->push($r + ['rank' => $rank]);
        }

        return $out;
    }

    /** Each subject's top 3 (passing students only): subject => rows with 'grade' and 'place' (ties share a place). */
    public static function bestPerSubject(Collection $rows): Collection
    {
        $subjects = $rows->flatMap(fn ($r) => array_keys($r['grades']))->unique()->sort()->values();

        return $subjects->mapWithKeys(function ($sub) use ($rows) {
            $ok = $rows->where('failed', false)->filter(fn ($r) => ($r['grades'][$sub] ?? null) !== null)->sortByDesc(fn ($r) => $r['grades'][$sub])->values();
            $out = collect();
            $place = 0;
            $prev = null;
            foreach ($ok as $i => $r) {
                $g = $r['grades'][$sub];
                if ($g !== $prev) {
                    $place = $i + 1;
                    $prev = $g;
                }
                if ($place > 3) {
                    break;
                }
                $out->push($r + ['grade' => $g, 'place' => $place]);
            }

            return [$sub => $out];
        })->filter(fn ($v) => $v->isNotEmpty());
    }

    /** Students with no absence and no late (daily attendance) during the period. */
    public static function perfectAttendance(Collection $sections, ?int $term): Collection
    {
        $out = collect();
        foreach ($sections as $s) {
            $cs = $s->classSubjects()->with('section.schoolYear', 'section.gradeLevel')->first();
            if (! $cs) {
                continue;
            }
            [$from, $to] = $term ? Grading::termRange($cs, $term) : [$s->schoolYear->starts_on->toDateString(), $s->schoolYear->ends_on->toDateString()];
            $recs = AttendanceRecord::whereNull('class_subject_id')->where('section_id', $s->id)->whereBetween('date', [$from, $to])->get()->groupBy('student_id');
            foreach ($s->students()->get() as $st) {
                $r = $recs[$st->id] ?? collect();
                if ($r->isNotEmpty() && $r->whereIn('status', ['absent', 'late'])->isEmpty()) {
                    $out->push(['student' => $st, 'section' => $s, 'days' => $r->count()]);
                }
            }
        }

        return $out->sortBy(fn ($x) => $x['student']->last_name)->values();
    }

    public static function nominations(Collection $sections, ?int $term, string $status): Collection
    {
        $ids = $sections->flatMap(fn ($s) => $s->students()->pluck('students.id'));

        return AwardNomination::with('award', 'student', 'nominator')->whereIn('student_id', $ids)->where('school_year_id', SchoolYear::current()?->id)
            ->where('status', $status)->when($term, fn ($q) => $q->where(fn ($w) => $w->where('term', $term)->orWhereNull('term')))->latest()->get();
    }
}
