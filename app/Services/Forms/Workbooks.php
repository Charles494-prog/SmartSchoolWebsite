<?php

namespace App\Services\Forms;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Loads the bundled DepEd templates (resources/form-templates) and writes filled copies. */
class Workbooks
{
    public static function path(string $template): string
    {
        $path = resource_path('form-templates/'.basename($template));
        if (! is_file($path)) {
            throw new \RuntimeException('Form template missing: '.$template);
        }

        return $path;
    }

    /** Parsed templates kept while the test suite runs (parsing the class workbooks is the slow part). */
    private static array $parsed = [];

    public static function load(string $template): Spreadsheet
    {
        // The DepEd class workbooks are large; give the reader room.
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 1024) {
            ini_set('memory_limit', '1024M');
        }
        if (app()->runningUnitTests()) {
            self::$parsed[$template] ??= IOFactory::createReader('Xlsx')->load(self::path($template));

            return clone self::$parsed[$template];
        }

        return IOFactory::createReader('Xlsx')->load(self::path($template));
    }

    /** Write a value unless the cell holds one of the template's formulas (those are never overwritten). */
    public static function setIfInput(Worksheet $ws, array|string $cell, mixed $value): bool
    {
        $current = $ws->getCell($cell)->getValue();
        if (is_string($current) && str_starts_with($current, '=')) {
            return false;
        }
        $ws->getCell($cell)->setValue($value);

        return true;
    }

    /** Excel recalculates the template's formulas when the file is opened. */
    public static function toString(Spreadsheet $wb): string
    {
        $writer = new Xlsx($wb);
        $writer->setPreCalculateFormulas(false);
        ob_start();
        $writer->save('php://output');
        $out = (string) ob_get_clean();
        $wb->disconnectWorksheets();

        return $out;
    }
}
