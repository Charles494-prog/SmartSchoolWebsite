<?php

namespace App\Services\Forms;

use App\Models\Section;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * SF8 Learner's Basic Health and Nutrition Report, filled into the DepEd template from the
 * baseline or endline height and weight. BMI is computed here; the BMI-for-age category uses the
 * WHO reference table bundled in the template's helper sheet (ages 5 to 19).
 * Height-for-age is left for the nurse to fill in (no reference table in the template).
 */
class Sf8
{
    public const CATEGORIES = ['Severely Wasted', 'Wasted', 'Normal', 'Overweight', 'Obese'];

    public static function fill(Section $section, string $checkpoint): Spreadsheet
    {
        $wb = Workbooks::load('sf8.xlsx');
        $ws = $wb->getSheetByName('Nutritional Status');
        $table = self::referenceTable($wb->getSheetByName('Sir Wedz Helper Tables'));
        $h = DataCatalog::school($section);
        foreach (['E5' => 'school_name', 'I5' => 'district', 'L5' => 'division', 'O5' => 'region', 'C7' => 'school_id', 'F7' => 'grade_level', 'H7' => 'section', 'O7' => 'school_year'] as $cell => $key) {
            Workbooks::setIfInput($ws, $cell, $h[$key]);
        }

        $measured = Measurements::forCheckpoint($section, $checkpoint);
        [$boyRows, $girlRows] = self::slots($ws);
        $summary = [array_fill(0, 5, 0), array_fill(0, 5, 0)];
        [$boys, $girls] = DataCatalog::learners($section)->partition(fn ($s) => DataCatalog::isMale($s));
        foreach ([[$boys, $boyRows, 0], [$girls, $girlRows, 1]] as [$group, $slots, $sex]) {
            foreach ($group->values() as $i => $s) {
                $m = $measured[$s->id] ?? null;
                $category = null;
                if ($m && $s->birthdate) {
                    $category = self::category($table, $sex === 0, (int) $s->birthdate->diffInMonths($m->measured_on), $m->bmi());
                    if ($category !== null) {
                        $summary[$sex][array_search($category, self::CATEGORIES, true)]++;
                    }
                }
                if (! isset($slots[$i])) {
                    continue;
                }
                $r = $slots[$i];
                $ws->setCellValueExplicit('B'.$r, (string) $s->lrn, DataType::TYPE_STRING);
                Workbooks::setIfInput($ws, 'C'.$r, DataCatalog::name($s));
                Workbooks::setIfInput($ws, 'G'.$r, $s->birthdate?->format('m/d/Y'));
                if ($m) {
                    Workbooks::setIfInput($ws, 'H'.$r, $s->birthdate ? (int) $s->birthdate->diffInYears($m->measured_on) : null);
                    Workbooks::setIfInput($ws, 'I'.$r, $m->weight_kg);
                    Workbooks::setIfInput($ws, 'J'.$r, $m->heightM());
                    Workbooks::setIfInput($ws, 'K'.$r, round($m->heightM() ** 2, 4));
                    Workbooks::setIfInput($ws, 'L'.$r, $m->bmi());
                    Workbooks::setIfInput($ws, 'M'.$r, $category);
                }
            }
        }
        foreach ([114 => $summary[0], 115 => $summary[1], 116 => array_map(fn ($a, $b) => $a + $b, $summary[0], $summary[1])] as $r => $counts) {
            foreach (['C', 'E', 'F', 'G', 'H'] as $i => $col) {
                Workbooks::setIfInput($ws, $col.$r, $counts[$i]);
            }
            Workbooks::setIfInput($ws, 'I'.$r, array_sum($counts));
        }

        return $wb;
    }

    /** BMI-for-age category, or null outside the 5-19 range or without a BMI. */
    public static function category(array $table, bool $male, int $months, ?float $bmi): ?string
    {
        $limits = $table[$male ? 'm' : 'f'][$months] ?? null;
        if ($bmi === null || ! $limits) {
            return null;
        }
        foreach ($limits as $i => $upper) {
            if ($bmi <= $upper) {
                return self::CATEGORIES[$i];
            }
        }

        return 'Obese';
    }

    /** months => [severely wasted up to, wasted up to, normal up to, overweight up to] for boys (m) and girls (f). */
    public static function referenceTable(Worksheet $ref): array
    {
        $out = ['m' => [], 'f' => []];
        for ($r = 5; $r <= 300; $r++) {
            $months = $ref->getCell('C'.$r)->getValue();
            if (! is_numeric($months)) {
                continue;
            }
            $e = (float) $ref->getCell('E'.$r)->getValue();
            $n = (float) $ref->getCell('N'.$r)->getValue();
            $out['m'][(int) $months] = [$e, $e + 0.9, (float) $ref->getCell('I'.$r)->getValue(), (float) $ref->getCell('K'.$r)->getValue()];
            $out['f'][(int) $months] = [$n, (float) $ref->getCell('P'.$r)->getValue(), (float) $ref->getCell('R'.$r)->getValue(), (float) $ref->getCell('T'.$r)->getValue()];
        }

        return $out;
    }

    /** Learner rows: the template numbers boys from row 11 and girls from row 63 (the girls list starts below its label). */
    private static function slots(Worksheet $ws): array
    {
        $boys = $girls = [];
        for ($r = 12; $r <= 108; $r++) {
            $f = (string) $ws->getCell('A'.$r)->getValue();
            if (str_contains($f, '$C$11')) {
                $boys[] = $r;
            } elseif (str_contains($f, '$C$63') && $r > 64) {
                $girls[] = $r;
            }
        }

        return [$boys, $girls];
    }
}
