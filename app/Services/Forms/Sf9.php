<?php

namespace App\Services\Forms;

use App\Models\Section;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * SF9 report card, filled into the DepEd class workbook for the section's level
 * (Kinder, Grade 1, 2, 3, 4-10, SHS). Fills the INPUT DATA sheet (school and learners),
 * numeric term grades in each TERM n SUMMARY sheet (columns matched by subject name),
 * days present in the attendance summary and class days on the SF9 sheet.
 * Kinder and Grade 1 use descriptive ratings, so only learners and attendance are filled there.
 */
class Sf9
{
    private const ALIASES = [
        'araling panlipunan' => 'ap', 'edukasyon sa pagpapakatao' => 'gmrc', 'values education' => 'gmrc', 'esp' => 'gmrc',
        'technology and livelihood education' => 'tle', 'epp' => 'tle', 'music arts physical education and health' => 'mapeh',
    ];

    public static function template(Section $section): string
    {
        $name = strtolower((string) $section->gradeLevel?->name);
        $n = (int) preg_replace('/\D/', '', $name);

        return match (true) {
            str_contains($name, 'kinder') || $name === 'k' => 'sf9-kinder.xlsx',
            $n === 1 => 'sf9-g1.xlsx',
            $n === 2 => 'sf9-g2.xlsx',
            $n === 3 => 'sf9-g3.xlsx',
            $n >= 11 => 'sf9-shs.xlsx',
            default => 'sf9-g4-10.xlsx',
        };
    }

    public static function fill(Section $section): Spreadsheet
    {
        $wb = Workbooks::load(self::template($section));
        $h = DataCatalog::school($section);
        $in = $wb->getSheetByName('INPUT DATA');
        foreach (['F10' => 'region', 'F11' => 'division', 'F15' => 'school_id', 'F16' => 'school_name', 'F18' => 'school_year', 'F19' => 'school_head', 'F26' => 'adviser', 'F27' => 'grade_level', 'F28' => 'section'] as $cell => $key) {
            $in->setCellValue($cell, $h[$key]);
        }

        $learners = DataCatalog::learners($section);
        [$boys, $girls] = $learners->partition(fn ($s) => DataCatalog::isMale($s));
        $byInputRow = []; // 'L11' => student
        foreach ([[$boys, 'L', 'M', 'N'], [$girls, 'Q', 'R', 'S']] as [$group, $cName, $cLrn, $cBirth]) {
            foreach ($group->values()->take(50) as $i => $s) {
                $row = 11 + $i;
                $in->setCellValue($cName.$row, DataCatalog::name($s));
                $in->setCellValueExplicit($cLrn.$row, (string) $s->lrn, DataType::TYPE_STRING);
                $in->setCellValue($cBirth.$row, $s->birthdate ? ExcelDate::PHPToExcel($s->birthdate->toDateString()) : null);
                $byInputRow[$cName.$row] = $s;
            }
        }

        $cards = DataCatalog::reportCards($section);
        $attendance = DataCatalog::daysPresentByMonth($section);

        foreach ($wb->getWorksheetIterator() as $ws) {
            $title = strtoupper($ws->getTitle());
            if (preg_match('/^TERM (\d) SUMMARY$/', $title, $m)) {
                self::fillTerm($ws, (int) $m[1], $byInputRow, $cards);
            } elseif (str_contains($title, 'ATTENDANCE')) {
                self::fillAttendance($ws, $byInputRow, $attendance);
            } elseif (str_starts_with($title, 'SF9')) {
                self::fillClassDays($ws, $attendance['_days']);
                if ($first = $learners->first()) {
                    self::setIfInput($ws, 'C17', DataCatalog::name($first));
                }
            }
        }

        return $wb;
    }

    /** Learner rows of a summary sheet: row => 'L11' (the INPUT DATA cell its name formula points at). */
    private static function learnerRows(Worksheet $ws): array
    {
        $rows = [];
        $max = min($ws->getHighestRow(), 260);
        for ($r = 1; $r <= $max; $r++) {
            $f = (string) $ws->getCell('C'.$r)->getValue();
            if (preg_match("/'INPUT DATA'!\\$?([LQ])\\$?(\\d+)/", $f, $m)) {
                $rows[$r] = $m[1].$m[2];
            }
        }

        return $rows;
    }

    private static function norm(string $s): string
    {
        $s = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($s)));

        return self::ALIASES[$s] ?? $s;
    }

    private static function fillTerm(Worksheet $ws, int $term, array $byInputRow, array $cards): void
    {
        $rows = self::learnerRows($ws);
        if (! $rows) {
            return;
        }
        $firstRow = array_key_first($rows);
        // Subject header cells sit in the few rows above the first learner, from column K on.
        $headers = [];
        $lastCol = Coordinate::columnIndexFromString($ws->getHighestColumn());
        for ($r = max(1, $firstRow - 5); $r < $firstRow; $r++) {
            for ($c = 11; $c <= $lastCol; $c++) {
                $v = $ws->getCell([$c, $r])->getValue();
                if (is_string($v) && trim($v) !== '' && ! isset($headers[$c])) {
                    $headers[$c] = self::norm($v);
                }
            }
        }
        foreach ($rows as $r => $ref) {
            $s = $byInputRow[$ref] ?? null;
            if (! $s || ! isset($cards[$s->id])) {
                continue;
            }
            foreach ($cards[$s->id]['subjects'] as $subject) {
                $grade = $subject['terms'][$term] ?? null;
                if ($grade === null) {
                    continue;
                }
                $want = self::norm($subject['name']);
                foreach ($headers as $c => $head) {
                    if ($head === $want || (strlen($head) > 3 && str_contains($want, $head)) || (strlen($want) > 3 && str_contains($head, $want))) {
                        if (self::setIfInput($ws, [$c, $r], $grade)) {
                            break;
                        }
                    }
                }
            }
        }
    }

    private static function fillAttendance(Worksheet $ws, array $byInputRow, array $attendance): void
    {
        // Month header: JUN .. APR across consecutive columns.
        $monthCols = [];
        for ($r = 1; $r <= 20 && ! $monthCols; $r++) {
            for ($c = 1; $c <= 30; $c++) {
                if (strtoupper(trim((string) $ws->getCell([$c, $r])->getValue())) === 'JUN') {
                    foreach ([6, 7, 8, 9, 10, 11, 12, 1, 2, 3, 4] as $i => $month) {
                        $monthCols[$month] = $c + $i;
                    }
                    break;
                }
            }
        }
        foreach (self::learnerRows($ws) as $r => $ref) {
            if (! ($s = $byInputRow[$ref] ?? null)) {
                continue;
            }
            foreach ($monthCols as $month => $c) {
                if (isset($attendance[$s->id][$month])) {
                    self::setIfInput($ws, [$c, $r], $attendance[$s->id][$month]);
                }
            }
        }
    }

    private static function fillClassDays(Worksheet $ws, array $days): void
    {
        for ($r = 1; $r <= 12; $r++) {
            for ($c = 1; $c <= 30; $c++) {
                if (str_contains(strtolower((string) $ws->getCell([$c, $r])->getValue()), 'no. of class days')) {
                    foreach ([6, 7, 8, 9, 10, 11, 12, 1, 2, 3, 4] as $i => $month) {
                        if (isset($days[$month])) {
                            self::setIfInput($ws, [$c + 1 + $i, $r], $days[$month]);
                        }
                    }

                    return;
                }
            }
        }
    }

    /** Never overwrite the template's own formulas. */
    private static function setIfInput(Worksheet $ws, array|string $cell, mixed $value): bool
    {
        $current = $ws->getCell($cell)->getValue();
        if (is_string($current) && str_starts_with($current, '=')) {
            return false;
        }
        $ws->getCell($cell)->setValue($value);

        return true;
    }
}
