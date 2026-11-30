<?php

namespace App\Services\Forms;

use App\Models\LearnerMeasurement;
use App\Models\Section;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Height and weight per learner, taken at the start and end of the school year (SF8). */
class Measurements
{
    /** [student_id] => LearnerMeasurement for the section's school year (one query). */
    public static function forCheckpoint(Section $section, string $checkpoint): array
    {
        return LearnerMeasurement::where('school_year_id', $section->school_year_id)->where('checkpoint', $checkpoint)
            ->whereIn('student_id', $section->students()->select('id'))->get()->keyBy('student_id')->all();
    }

    /** $rows is [student_id] => ['weight' => kg, 'height' => cm]. Both blank removes the record. */
    public static function save(Section $section, string $checkpoint, string $measuredOn, array $rows, User $by): int
    {
        $enrolled = $section->students()->pluck('id')->flip();
        $current = self::forCheckpoint($section, $checkpoint);
        $changed = 0;
        $date = Carbon::parse($measuredOn)->toDateString();
        DB::transaction(function () use ($section, $checkpoint, $rows, $by, $enrolled, $current, $date, &$changed) {
            foreach ($rows as $studentId => $row) {
                if (! isset($enrolled[(int) $studentId]) || ! is_array($row)) {
                    continue;
                }
                $w = $row['weight'] ?? null;
                $h = $row['height'] ?? null;
                $old = $current[$studentId] ?? null;
                if (($w === null || $w === '') && ($h === null || $h === '')) {
                    if ($old) {
                        $old->delete();
                        $changed++;
                    }

                    continue;
                }
                if ($old && abs($old->weight_kg - (float) $w) < 0.001 && abs($old->height_cm - (float) $h) < 0.001) {
                    continue;
                }
                LearnerMeasurement::updateOrCreate(
                    ['student_id' => (int) $studentId, 'school_year_id' => $section->school_year_id, 'checkpoint' => $checkpoint],
                    ['weight_kg' => (float) $w, 'height_cm' => (float) $h, 'measured_on' => $date, 'recorded_by' => $by->id],
                );
                $changed++;
            }
        });

        return $changed;
    }
}
