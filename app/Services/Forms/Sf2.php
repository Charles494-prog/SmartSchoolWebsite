<?php

namespace App\Services\Forms;

use App\Models\Section;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/** SF2 Daily Attendance Report of Learners, filled into the DepEd editable workbook. */
class Sf2
{
    private const FIRST_DAY_COL = 4;   // D

    private const DAY_COLS = 25;       // D..AB

    private const MALE_START = 13;

    private const MALE_SLOTS = 21;     // rows 13..33, total at 34

    private const FEMALE_SLOTS = 25;   // rows 35..59, total at 60, combined at 61

    public static function fill(Section $section, string $month): Spreadsheet
    {
        $wb = Workbooks::load('sf2.xlsx');
        $ws = $wb->getSheet(0);
        $h = DataCatalog::school($section);
        $ws->setCellValue('C6', $h['school_id']);
        $ws->setCellValue('K6', $h['school_year']);
        $ws->setCellValue('X6', Carbon::parse($month.'-01')->format('F Y'));
        $ws->setCellValue('C8', $h['school_name']);
        $ws->setCellValue('X8', $h['grade_level']);
        $ws->setCellValue('AC8', $h['section']);

        $days = array_slice(DataCatalog::schoolDays($month), 0, self::DAY_COLS);
        foreach ($days as $i => $d) {
            $col = Coordinate::stringFromColumnIndex(self::FIRST_DAY_COL + $i);
            $ws->setCellValue($col.'11', $d->day);
            $ws->setCellValue($col.'12', ['', 'M', 'T', 'W', 'TH', 'F'][$d->dayOfWeekIso]);
        }
        for ($i = count($days); $i < self::DAY_COLS; $i++) {
            $col = Coordinate::stringFromColumnIndex(self::FIRST_DAY_COL + $i);
            $ws->setCellValue($col.'12', '');
        }

        $learners = DataCatalog::learners($section);
        $att = DataCatalog::attendanceByDay($section, $month);
        [$boys, $girls] = $learners->partition(fn ($s) => DataCatalog::isMale($s));

        // Grow the learner blocks when a class is bigger than the printed form.
        $extraBoys = max(0, $boys->count() - self::MALE_SLOTS);
        if ($extraBoys) {
            $ws->insertNewRowBefore(self::MALE_START + self::MALE_SLOTS, $extraBoys);
        }
        $maleTotal = self::MALE_START + self::MALE_SLOTS + $extraBoys;
        $femaleStart = $maleTotal + 1;
        $extraGirls = max(0, $girls->count() - self::FEMALE_SLOTS);
        if ($extraGirls) {
            $ws->insertNewRowBefore($femaleStart + self::FEMALE_SLOTS, $extraGirls);
        }
        $femaleTotal = $femaleStart + self::FEMALE_SLOTS + $extraGirls;

        $perDay = ['m' => array_fill(0, count($days), 0), 'f' => array_fill(0, count($days), 0)];
        $write = function ($group, int $start, string $key) use ($ws, $days, $att, &$perDay) {
            $row = $start;
            foreach ($group->values() as $n => $s) {
                $ws->setCellValue('A'.$row, $n + 1);
                $ws->setCellValue('B'.$row, DataCatalog::name($s));
                $absent = $tardy = 0;
                foreach ($days as $i => $d) {
                    $status = $att[$s->id][$d->toDateString()] ?? null;
                    $mark = match ($status) {
                        'absent' => 'x',
                        'late' => 'T',
                        default => '',
                    };
                    $absent += $status === 'absent' ? 1 : 0;
                    $tardy += $status === 'late' ? 1 : 0;
                    if (in_array($status, ['present', 'late', 'excused'], true)) {
                        $perDay[$key][$i]++;
                    }
                    $ws->setCellValue(Coordinate::stringFromColumnIndex(self::FIRST_DAY_COL + $i).$row, $mark);
                }
                $ws->setCellValue('AC'.$row, $absent);
                $ws->setCellValue('AD'.$row, $tardy);
                $row++;
            }
        };
        $write($boys, self::MALE_START, 'm');
        $write($girls, $femaleStart, 'f');
        foreach ($days as $i => $d) {
            $col = Coordinate::stringFromColumnIndex(self::FIRST_DAY_COL + $i);
            $ws->setCellValue($col.$maleTotal, $perDay['m'][$i]);
            $ws->setCellValue($col.$femaleTotal, $perDay['f'][$i]);
            $ws->setCellValue($col.($femaleTotal + 1), $perDay['m'][$i] + $perDay['f'][$i]);
        }

        return $wb;
    }
}
