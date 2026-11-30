<?php

namespace App\Services\Forms;

use App\Models\Section;
use Barryvdh\DomPDF\Facade\Pdf;

/** SF1 School Register, laid out like the DepEd PDF (legal, landscape). */
class Sf1
{
    public static function rows(Section $section): array
    {
        $rows = DataCatalog::learners($section)->map(function ($s) use ($section) {
            $father = DataCatalog::guardian($s, 'father');
            $mother = DataCatalog::guardian($s, 'mother');
            $g = DataCatalog::guardian($s);
            $isParent = $g && ($g->is($father) || $g->is($mother));

            return [
                'male' => DataCatalog::isMale($s), 'lrn' => $s->lrn, 'name' => DataCatalog::name($s),
                'sex' => DataCatalog::isMale($s) ? 'M' : 'F', 'birthdate' => $s->birthdate?->format('m/d/Y'),
                'age' => DataCatalog::ageJune($s, $section), 'religion' => $s->religion, 'address' => $s->address,
                'father' => $father?->name, 'mother' => $mother ? ($mother->maiden_name ?: $mother->name) : null,
                'guardian' => $isParent ? null : $g?->name, 'relationship' => $isParent ? null : $g?->pivot->relationship,
                'phone' => $g?->phone,
            ];
        });

        return [$rows->where('male', true)->values(), $rows->where('male', false)->values()];
    }

    public static function render(Section $section): string
    {
        [$boys, $girls] = self::rows($section);

        return Pdf::loadView('forms.pdf.sf1', ['h' => DataCatalog::school($section), 'boys' => $boys, 'girls' => $girls])
            ->setPaper('legal', 'landscape')->output();
    }
}
