<?php

namespace App\Services\Forms;

use App\Models\ClassSubject;
use App\Models\Score;
use App\Services\Grading;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

/**
 * E-Class Record for one class and grading period, in the DepEd class record layout:
 * learners (boys then girls), each component's scores with the highest possible score (HPS) row,
 * total, percentage score and weighted score, then the initial and quarterly grade.
 * Built from the gradebook in three grouped queries (learners, assessments, scores).
 */
class Ecr
{
    public static function fill(ClassSubject $cs, int $term): Spreadsheet
    {
        $cs->loadMissing('subject', 'teacher', 'section.gradeLevel', 'section.schoolYear');
        $h = DataCatalog::school($cs->section);
        $learners = $cs->section->students()->get();
        $assessments = $cs->assessments()->where('term', $term)->orderBy('given_on')->orderBy('id')->get()->groupBy('component');
        $scores = Score::whereIn('assessment_id', $assessments->flatten()->pluck('id'))->get()->groupBy('student_id')
            ->map(fn ($g) => $g->keyBy('assessment_id'));
        $weights = array_filter($cs->weights($term), fn ($w) => $w > 0);
        $att = isset($weights['at']) ? Grading::attendanceTotals($cs, $term) : [];

        $wb = new Spreadsheet;
        $ws = $wb->getActiveSheet();
        $ws->setTitle('Term '.$term);
        $ws->setCellValue('A1', 'CLASS RECORD');
        $ws->setCellValue('A2', '(Pursuant to DepEd Order 8, series of 2015)');
        foreach ([['REGION', $h['region'], 'DIVISION', $h['division'], 'SCHOOL ID', $h['school_id']],
            ['SCHOOL NAME', $h['school_name'], 'SCHOOL YEAR', $h['school_year'], 'TERM', 'Term '.$term],
            ['GRADE & SECTION', $h['grade_level'].' – '.$h['section'], 'TEACHER', (string) $cs->teacher?->name, 'SUBJECT', (string) $cs->subject?->name]] as $i => $row) {
            $ws->fromArray($row, null, 'A'.(4 + $i));
        }

        // Header rows 8 (component), 9 (item number / title), 10 (HPS).
        $col = 3;
        $ws->setCellValue('A8', 'No.');
        $ws->setCellValue('B8', "LEARNERS' NAMES");
        $ws->setCellValue('B10', 'HIGHEST POSSIBLE SCORE');
        $layout = []; // component => [assessment columns, total col, ps col, ws col]
        foreach ($weights as $c => $w) {
            $items = $assessments[$c] ?? collect();
            $start = $col;
            $ws->setCellValue([$col, 8], strtoupper(Grading::componentLabel($c)).' ('.$w.'%)');
            $cols = [];
            if ($c === 'at') {
                $ws->setCellValue([$col, 9], 'Days present');
                $cols['at'] = $col++;
            }
            foreach ($items->values() as $i => $a) {
                $ws->setCellValue([$col, 9], ($i + 1).'. '.$a->title);
                $ws->setCellValue([$col, 10], $a->max_score);
                $cols[$a->id] = $col++;
            }
            $layout[$c] = [$cols, $col, $col + 1, $col + 2];
            foreach (['Total', 'PS', 'WS'] as $k => $label) {
                $ws->setCellValue([$col + $k, 9], $label);
            }
            $ws->setCellValue([$col, 10], $c === 'at' ? null : $items->sum('max_score'));
            $ws->setCellValue([$col + 1, 10], 100);
            $ws->setCellValue([$col + 2, 10], $w.'%');
            $col += 3;
            $ws->mergeCells([$start, 8, $col - 1, 8]);
        }
        $initialCol = $col;
        $ws->setCellValue([$col, 8], 'Initial Grade');
        $ws->setCellValue([$col + 1, 8], 'Quarterly Grade');

        $r = 11;
        [$boys, $girls] = $learners->partition(fn ($s) => DataCatalog::isMale($s));
        foreach (['MALE' => $boys, 'FEMALE' => $girls] as $label => $group) {
            $ws->setCellValue('B'.$r, $label);
            $ws->getStyle('B'.$r)->getFont()->setBold(true);
            $r++;
            foreach ($group->values() as $i => $s) {
                $ws->setCellValue('A'.$r, $i + 1);
                $ws->setCellValue('B'.$r, DataCatalog::name($s));
                $mine = $scores[$s->id] ?? collect();
                $totals = [];
                foreach ($layout as $c => [$cols, $tCol, $psCol, $wsCol]) {
                    if ($c === 'at') {
                        $totals['at'] = $att[$s->id] ?? [0.0, 0.0];
                        $ws->setCellValue([$cols['at'], $r], $totals['at'][0]);
                        $ws->setCellValue([$tCol, $r], $totals['at'][0].' / '.$totals['at'][1]);
                    } else {
                        $sum = 0.0;
                        $max = 0.0;
                        foreach (($assessments[$c] ?? collect()) as $a) {
                            $score = $mine[$a->id]->score ?? null;
                            $ws->setCellValue([$cols[$a->id], $r], $score === null ? null : (float) $score);
                            $sum += (float) $score;
                            $max += (float) $a->max_score;
                        }
                        $totals[$c] = [$sum, $max];
                        $ws->setCellValue([$tCol, $r], $max > 0 ? $sum : null);
                    }
                    [$sc, $mx] = $totals[$c];
                    $ps = $mx > 0 ? round($sc / $mx * 100, 2) : null;
                    $ws->setCellValue([$psCol, $r], $ps);
                    $ws->setCellValue([$wsCol, $r], $ps === null ? null : round($ps * $weights[$c] / 100, 2));
                }
                $initial = Grading::initialGrade($totals, $weights);
                $ws->setCellValue([$initialCol, $r], $initial);
                $ws->setCellValue([$initialCol + 1, $r], Grading::quarterly($initial));
                $r++;
            }
        }

        $last = Coordinate::stringFromColumnIndex($initialCol + 1);
        $ws->getStyle('A8:'.$last.($r - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $ws->getStyle('A8:'.$last.'10')->getFont()->setBold(true);
        $ws->getStyle('A8:'.$last.'10')->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->getColumnDimension('B')->setWidth(34);
        $ws->freezePane('C11');

        return $wb;
    }
}
