<?php

namespace App\Services\Forms;

use App\Models\CoreValueRating;
use App\Models\Section;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** DepEd core values (Maka-Diyos, Makatao, Makakalikasan, Makabansa) rated per learner each term for SF9. */
class CoreValues
{
    /** behavior key => [core value, behavior statement]. Same order as the SF9 report card. */
    public const BEHAVIORS = [
        'diyos_1' => ['Maka-Diyos', 'Expresses one\'s spiritual beliefs while respecting the spiritual beliefs of others'],
        'diyos_2' => ['Maka-Diyos', 'Shows adherence to ethical principles by upholding truth'],
        'tao_1' => ['Makatao', 'Is sensitive to individual, social and cultural differences'],
        'tao_2' => ['Makatao', 'Demonstrates contributions toward solidarity'],
        'kalikasan_1' => ['Makakalikasan', 'Cares for the environment and utilizes resources wisely, judiciously and economically'],
        'bansa_1' => ['Makabansa', 'Demonstrates pride in being a Filipino; exercises the rights and responsibilities of a Filipino citizen'],
        'bansa_2' => ['Makabansa', 'Demonstrates appropriate behavior in carrying out activities in the school, community and country'],
    ];

    public const RATINGS = ['AO' => 'Always observed', 'SO' => 'Sometimes observed', 'RO' => 'Rarely observed', 'NO' => 'Not observed'];

    /** [student_id][behavior] => rating for one term (one query). */
    public static function forTerm(Section $section, int $term): array
    {
        $out = [];
        CoreValueRating::where('section_id', $section->id)->where('term', $term)->get(['student_id', 'behavior', 'rating'])
            ->each(function ($r) use (&$out) {
                $out[$r->student_id][$r->behavior] = $r->rating;
            });

        return $out;
    }

    /** [student_id][term][behavior] => rating for the whole year (one query). */
    public static function forYear(Section $section): array
    {
        $out = [];
        CoreValueRating::where('section_id', $section->id)->get(['student_id', 'term', 'behavior', 'rating'])
            ->each(function ($r) use (&$out) {
                $out[$r->student_id][$r->term][$r->behavior] = $r->rating;
            });

        return $out;
    }

    /**
     * Save the grid. $grid is [student_id][behavior] => rating|''. Blank clears a rating.
     * Only learners enrolled in the section are accepted. Returns the number of changed cells.
     */
    public static function save(Section $section, int $term, array $grid, User $by): int
    {
        $enrolled = $section->students()->pluck('id')->flip();
        $current = self::forTerm($section, $term);
        $changed = 0;
        DB::transaction(function () use ($section, $term, $grid, $by, $enrolled, $current, &$changed) {
            foreach ($grid as $studentId => $row) {
                if (! isset($enrolled[(int) $studentId]) || ! is_array($row)) {
                    continue;
                }
                foreach (self::BEHAVIORS as $key => $_) {
                    $new = strtoupper(trim((string) ($row[$key] ?? '')));
                    $old = $current[$studentId][$key] ?? '';
                    if ($new === $old || ($new !== '' && ! isset(self::RATINGS[$new]))) {
                        continue;
                    }
                    $where = ['student_id' => (int) $studentId, 'section_id' => $section->id, 'term' => $term, 'behavior' => $key];
                    if ($new === '') {
                        CoreValueRating::where($where)->first()?->delete();
                    } else {
                        CoreValueRating::updateOrCreate($where, ['rating' => $new, 'school_year_id' => $section->school_year_id, 'recorded_by' => $by->id]);
                    }
                    $changed++;
                }
            }
        });

        return $changed;
    }
}
