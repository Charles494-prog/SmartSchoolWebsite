<?php

namespace App\Services\Forms;

use App\Models\Section;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/** SF3 Books Issued and Returned, laid out like the DepEd PDF (legal, landscape), from library loans. */
class Sf3
{
    /** The form has room for this many book columns. */
    public const MAX_BOOKS = 8;

    public static function data(Section $section): array
    {
        $section->loadMissing('schoolYear');
        $sy = $section->schoolYear;
        $loans = DataCatalog::booksIssued($section)->map(fn ($l) => $l->filter(function ($loan) use ($sy) {
            return ! $sy?->starts_on || ! $sy?->ends_on
                || $loan->borrowed_on->betweenIncluded(Carbon::parse($sy->starts_on), Carbon::parse($sy->ends_on));
        }));
        // Columns: the books issued most often in this section.
        $books = $loans->flatten()->groupBy('book_id')->sortByDesc(fn ($g) => $g->count())->take(self::MAX_BOOKS)
            ->map(fn ($g) => $g->first()->book)->filter()->values();
        $rows = DataCatalog::learners($section)->map(function ($s) use ($loans, $books) {
            $mine = ($loans[$s->id] ?? collect())->sortByDesc('borrowed_on')->groupBy('book_id');
            $cells = $books->map(fn ($b) => ($l = $mine[$b->id][0] ?? null)
                ? ['issued' => $l->borrowed_on->format('m/d/Y'), 'returned' => $l->returned_on?->format('m/d/Y')] : null)->all();
            $unreturned = ($loans[$s->id] ?? collect())->whereNull('returned_on')->count();

            return ['male' => DataCatalog::isMale($s), 'name' => DataCatalog::name($s), 'lrn' => $s->lrn, 'cells' => $cells,
                'remarks' => $unreturned ? $unreturned.' not returned' : null];
        });

        return ['h' => DataCatalog::school($section), 'books' => $books,
            'boys' => $rows->where('male', true)->values(), 'girls' => $rows->where('male', false)->values()];
    }

    public static function render(Section $section): string
    {
        return Pdf::loadView('forms.pdf.sf3', self::data($section))->setPaper('legal', 'landscape')->output();
    }
}
