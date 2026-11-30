<?php

namespace App\Services\Forms;

use App\Models\AttendanceRecord;
use App\Models\BookLoan;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Services\Grading;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Named data fields that official forms are filled from, and the queries behind them.
 * Everything for one section is loaded in a handful of grouped queries (no per-learner queries
 * except the report card, which reuses the section's class list).
 */
class DataCatalog
{
    /** key => [label, entity, source]. Mirrored into the data_catalog table. */
    public const FIELDS = [
        'learner_name' => ['Learner name (Last, First Middle)', 'learner', 'students.last_name, first_name, middle_name'],
        'lrn' => ['LRN', 'learner', 'students.lrn'],
        'sex' => ['Sex', 'learner', 'students.sex'],
        'birthdate' => ['Birthdate', 'learner', 'students.birthdate'],
        'age_june' => ['Age as of 1st Friday of June', 'learner', 'students.birthdate + school year start'],
        'religion' => ['Religion', 'learner', 'students.religion'],
        'address' => ['Address', 'learner', 'students.address'],
        'father_name' => ['Father\'s name', 'learner', 'guardians (relationship father)'],
        'mother_name' => ['Mother\'s maiden name', 'learner', 'guardians (relationship mother, maiden_name)'],
        'guardian' => ['Guardian name, relationship and phone', 'learner', 'guardians (primary)'],
        'attendance_by_day' => ['Daily attendance for a month', 'learner', 'attendance_records (class_subject_id null)'],
        'days_present_by_month' => ['Days present per month', 'learner', 'attendance_records (present/late)'],
        'school_days_by_month' => ['School days per month', 'section', 'distinct attendance_records.date per month'],
        'quarterly_grades' => ['Quarterly (term) grades per subject', 'learner', 'Grading::reportCard'],
        'general_average' => ['General average', 'learner', 'Grading::reportCard'],
        'core_values' => ['Core values ratings', 'learner', 'core_value_ratings'],
        'height_weight_bmi' => ['Height, weight and BMI', 'learner', 'learner_measurements'],
        'promotion' => ['Action taken and failed learning areas', 'learner', 'Grading::reportCard + enrollments.status'],
        'books_issued' => ['Books issued and returned', 'learner', 'book_loans'],
    ];

    /** School header values shared by every form. */
    public static function school(Section $section): array
    {
        $section->loadMissing('gradeLevel', 'schoolYear', 'adviser');

        return [
            'school_name' => (string) Setting::get('school_name'),
            'school_id' => (string) Setting::get('school_id'),
            'school_head' => (string) Setting::get('school_head'),
            'region' => (string) (Setting::get('school_region') ?? ''),
            'division' => (string) (Setting::get('school_division') ?? ''),
            'district' => (string) (Setting::get('school_district') ?? ''),
            'school_year' => (string) $section->schoolYear?->name,
            'grade_level' => (string) $section->gradeLevel?->name,
            'section' => $section->name,
            'adviser' => (string) $section->adviser?->name,
        ];
    }

    /** Enrolled learners, boys first then girls, alphabetical. */
    public static function learners(Section $section): Collection
    {
        return $section->students()->with('guardians')->get();
    }

    public static function name(Student $s): string
    {
        return trim($s->last_name.', '.$s->first_name.($s->middle_name ? ' '.$s->middle_name : '').($s->suffix ? ' '.$s->suffix : ''));
    }

    public static function isMale(Student $s): bool
    {
        return strtolower((string) $s->sex) === 'male' || strtoupper((string) $s->sex) === 'M';
    }

    public static function ageJune(Student $s, Section $section): ?int
    {
        if (! $s->birthdate) {
            return null;
        }
        $start = $section->schoolYear?->starts_on ? Carbon::parse($section->schoolYear->starts_on) : now();
        $june = Carbon::create($start->year, 6, 1);
        while (! $june->isFriday()) {
            $june->addDay();
        }

        return (int) $s->birthdate->diffInYears($june);
    }

    /** Guardian by relationship word (father/mother) or the primary one. */
    public static function guardian(Student $s, ?string $relationship = null)
    {
        $g = $s->guardians;
        if ($relationship) {
            return $g->first(fn ($x) => str_contains(strtolower((string) $x->pivot->relationship), $relationship));
        }

        return $g->firstWhere('pivot.is_primary', true) ?? $g->first();
    }

    /** Daily (adviser/gate) attendance for the month: [student_id][Y-m-d] => status. */
    public static function attendanceByDay(Section $section, string $month): array
    {
        $from = Carbon::parse($month.'-01');
        $out = [];
        AttendanceRecord::where('section_id', $section->id)->whereNull('class_subject_id')
            ->whereBetween('date', [$from->toDateString(), $from->copy()->endOfMonth()->toDateString()])
            ->get(['student_id', 'date', 'status'])
            ->each(function ($r) use (&$out) {
                $out[$r->student_id][$r->date->toDateString()] = $r->status;
            });

        return $out;
    }

    /** School days in a month: Monday to Friday. */
    public static function schoolDays(string $month): array
    {
        $d = Carbon::parse($month.'-01');
        $days = [];
        for ($x = $d->copy(); $x->month === $d->month; $x->addDay()) {
            if ($x->isWeekday()) {
                $days[] = $x->copy();
            }
        }

        return $days;
    }

    /** [student_id][month number] => days present (present or late), plus ['_days'][month] => days with records. */
    public static function daysPresentByMonth(Section $section): array
    {
        $out = ['_days' => []];
        $rows = AttendanceRecord::where('section_id', $section->id)->whereNull('class_subject_id')->get(['student_id', 'date', 'status']);
        foreach ($rows as $r) {
            $m = (int) $r->date->month;
            $out['_days'][$m][$r->date->toDateString()] = true;
            if (in_array($r->status, ['present', 'late'], true)) {
                $out[$r->student_id][$m] = ($out[$r->student_id][$m] ?? 0) + 1;
            }
        }
        $out['_days'] = array_map('count', $out['_days']);

        return $out;
    }

    /** [student_id] => Grading::reportCard() result, sharing one class list. */
    public static function reportCards(Section $section): array
    {
        $classes = $section->classSubjects()->with(['subject', 'section.gradeLevel', 'assessments'])->get();
        $out = [];
        Enrollment::with('student', 'section')->where('section_id', $section->id)->where('status', 'enrolled')->get()
            ->each(function ($e) use (&$out, $classes) {
                $out[$e->student_id] = Grading::reportCard($e, $classes);
            });

        return $out;
    }

    /** [student_id] => book loans with titles. */
    public static function booksIssued(Section $section): Collection
    {
        return BookLoan::with('book:id,title,category')->whereIn('student_id', $section->students()->select('id'))->get()->groupBy('student_id');
    }

    /**
     * End-of-year promotion rows for SF5, boys first then girls, alphabetical:
     * general average, action taken (PROMOTED / CONDITIONAL / RETAINED) and the learning areas not passed.
     * A promotion run already recorded on the enrollment wins; otherwise DepEd's rule applies
     * (passed everything: promoted; failed one or two areas: conditional; failed three or more or a failing average: retained).
     */
    public static function promotion(Section $section): Collection
    {
        $classes = $section->classSubjects()->with(['subject', 'section.gradeLevel', 'assessments'])->get();

        return Enrollment::with('student', 'section')->where('section_id', $section->id)
            ->whereIn('status', ['enrolled', 'promoted', 'retained', 'graduated'])->get()
            ->map(function ($e) use ($classes) {
                $rc = Grading::reportCard($e, $classes);
                $pass = (float) $rc['passing'];
                $subjects = collect($rc['subjects']);
                $failed = $subjects->filter(fn ($s) => $s['final'] !== null && $s['final'] < $pass)->pluck('name')->values();
                $incomplete = $subjects->filter(fn ($s) => $s['final'] === null)->pluck('name')->values();
                $ga = $e->general_average !== null ? (float) $e->general_average : $rc['general_average'];
                $action = match (true) {
                    in_array($e->status, ['promoted', 'graduated'], true) => 'PROMOTED',
                    $e->status === 'retained' => 'RETAINED',
                    $ga === null => null,
                    $failed->count() > 2 || $ga < $pass => 'RETAINED',
                    $failed->isNotEmpty() => 'CONDITIONAL',
                    default => 'PROMOTED',
                };

                return ['student' => $e->student, 'male' => self::isMale($e->student), 'name' => self::name($e->student),
                    'general_average' => $ga, 'action' => $action, 'failed' => $failed->all(), 'incomplete' => $incomplete->all()];
            })
            ->sortBy([['male', 'desc'], ['name', 'asc']])->values();
    }
}
