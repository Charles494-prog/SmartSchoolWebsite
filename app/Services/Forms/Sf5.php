<?php

namespace App\Services\Forms;

use App\Models\Section;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * SF5 Report on Promotion and Learning Progress, filled into the DepEd template
 * (Grades 1-12), or the Kinder version (Report on Promotion and Level of Proficiency).
 */
class Sf5
{
    /** Learner rows in the Grades 1-12 template: boys 13-32, girls 34-59. */
    public const BOY_ROWS = [13, 32];

    public const GIRL_ROWS = [34, 59];

    public static function isKinder(Section $section): bool
    {
        $name = strtolower((string) $section->gradeLevel?->name);

        return str_contains($name, 'kinder') || $name === 'k';
    }

    public static function fill(Section $section): Spreadsheet
    {
        $rows = DataCatalog::promotion($section);
        $h = DataCatalog::school($section);

        return self::isKinder($section) ? self::kinder($rows, $h) : self::graded($rows, $h);
    }

    private static function graded($rows, array $h): Spreadsheet
    {
        $wb = Workbooks::load('sf5.xlsx');
        $ws = $wb->getSheet(0);
        foreach (['C3' => 'region', 'E3' => 'division', 'J3' => 'district', 'C5' => 'school_id', 'G5' => 'school_year',
            'C7' => 'school_name', 'J7' => 'grade_level', 'M7' => 'section', 'L36' => 'adviser', 'L41' => 'school_head'] as $cell => $key) {
            Workbooks::setIfInput($ws, $cell, $h[$key]);
        }
        Workbooks::setIfInput($ws, 'J5', 'K to 12');

        $summary = ['PROMOTED' => [0, 0], 'CONDITIONAL' => [0, 0], 'RETAINED' => [0, 0]];
        $bands = [[0, 74.99], [75, 79.99], [80, 84.99], [85, 89.99], [90, 100]];
        $bandCount = array_fill(0, 5, [0, 0]);
        foreach ([[true, self::BOY_ROWS], [false, self::GIRL_ROWS]] as [$male, [$from, $to]]) {
            $r = $from;
            foreach ($rows->where('male', $male) as $row) {
                $sex = $male ? 0 : 1;
                if ($row['action']) {
                    $summary[$row['action']][$sex]++;
                }
                if ($row['general_average'] !== null) {
                    foreach ($bands as $i => [$lo, $hi]) {
                        if ($row['general_average'] >= $lo && $row['general_average'] <= $hi) {
                            $bandCount[$i][$sex]++;
                        }
                    }
                }
                if ($r > $to) {
                    continue; // the template has no more rows; counts still include the learner
                }
                $ws->setCellValueExplicit('A'.$r, (string) $row['student']->lrn, DataType::TYPE_STRING);
                Workbooks::setIfInput($ws, 'B'.$r, $row['name']);
                $ga = $row['general_average'];
                // Whole numbers unless the learner is an honor student (90 and up keeps two decimals).
                Workbooks::setIfInput($ws, 'F'.$r, $ga === null ? null : ($ga >= 90 ? round($ga, 2) : (int) round($ga)));
                Workbooks::setIfInput($ws, 'G'.$r, $row['action']);
                $areas = array_merge($row['failed'], array_map(fn ($n) => $n.' (incomplete)', $row['action'] ? [] : $row['incomplete']));
                Workbooks::setIfInput($ws, 'I'.$r, $areas ? implode(', ', $areas) : null);
                $r++;
            }
        }
        foreach (['PROMOTED' => 15, 'CONDITIONAL' => 17, 'RETAINED' => 19] as $status => $r) {
            self::counts($ws, $r, $summary[$status]);
        }
        foreach ([24, 26, 28, 30, 32] as $i => $r) {
            self::counts($ws, $r, $bandCount[$i]);
        }

        return $wb;
    }

    private static function kinder($rows, array $h): Spreadsheet
    {
        $wb = Workbooks::load('sf5-kinder.xlsx');
        $ws = $wb->getSheet(0);
        foreach (['D4' => 'school_name', 'H4' => 'district', 'K4' => 'division', 'T4' => 'region', 'D6' => 'school_id', 'G6' => 'section', 'L6' => 'school_year'] as $cell => $key) {
            Workbooks::setIfInput($ws, $cell, $h[$key]);
        }
        $ready = [0, 0];
        $needs = [0, 0];
        foreach ([[true, 13, 53], [false, 58, 91]] as [$male, $from, $to]) {
            $slots = self::nameRows($ws, $from, $to);
            $n = 0;
            foreach ($rows->where('male', $male) as $row) {
                $action = match ($row['action']) {
                    'PROMOTED' => 'Grade One Ready',
                    'RETAINED', 'CONDITIONAL' => 'Needs Further Intervention',
                    default => null,
                };
                if ($action === 'Grade One Ready') {
                    $ready[$male ? 0 : 1]++;
                } elseif ($action) {
                    $needs[$male ? 0 : 1]++;
                }
                if (! isset($slots[$n])) {
                    continue;
                }
                $r = $slots[$n++];
                Workbooks::setIfInput($ws, 'A'.$r, $n);
                $ws->setCellValueExplicit('B'.$r, (string) $row['student']->lrn, DataType::TYPE_STRING);
                Workbooks::setIfInput($ws, 'C'.$r, $row['name']);
                Workbooks::setIfInput($ws, 'I'.$r, $action);
            }
        }
        foreach ([12 => $ready, 14 => $needs] as $r => [$m, $f]) {
            Workbooks::setIfInput($ws, 'O'.$r, $m);
            Workbooks::setIfInput($ws, 'R'.$r, $f);
            Workbooks::setIfInput($ws, 'T'.$r, $m + $f);
        }

        return $wb;
    }

    private static function counts(Worksheet $ws, int $r, array $mf): void
    {
        Workbooks::setIfInput($ws, 'M'.$r, $mf[0]);
        Workbooks::setIfInput($ws, 'N'.$r, $mf[1]);
        Workbooks::setIfInput($ws, 'O'.$r, $mf[0] + $mf[1]);
    }

    /** Rows whose name cell (column C) is free or the top-left of a merged block. */
    private static function nameRows(Worksheet $ws, int $from, int $to): array
    {
        $covered = [];
        foreach ($ws->getMergeCells() as $range) {
            if (preg_match('/^C(\d+):F(\d+)$/', $range, $m)) {
                for ($r = (int) $m[1] + 1; $r <= (int) $m[2]; $r++) {
                    $covered[$r] = true;
                }
            }
        }
        $rows = [];
        for ($r = $from; $r <= $to; $r++) {
            if (! isset($covered[$r])) {
                $rows[] = $r;
            }
        }

        return $rows;
    }
}
