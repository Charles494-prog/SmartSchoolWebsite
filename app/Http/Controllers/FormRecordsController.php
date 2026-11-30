<?php

namespace App\Http\Controllers;

use App\Models\LearnerMeasurement;
use App\Models\Section;
use App\Services\Forms\CoreValues;
use App\Services\Forms\DataCatalog;
use App\Services\Forms\Measurements;
use App\Services\OfficialForms;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Source data that only the adviser records for the forms: core values (SF9) and height and weight (SF8). */
class FormRecordsController extends Controller
{
    private function terms(Section $section): array
    {
        return range(1, $section->loadMissing('gradeLevel')->gradeLevel?->terms ?: 4);
    }

    public function coreValues(Request $request, Section $section)
    {
        abort_unless(OfficialForms::isAdviser($request->user(), $section), 403);
        $terms = $this->terms($section);
        $term = in_array($request->integer('term'), $terms, true) ? $request->integer('term') : 1;
        $learners = DataCatalog::learners($section);
        $ratings = CoreValues::forTerm($section, $term);

        return view('forms.core-values', compact('section', 'terms', 'term', 'learners', 'ratings'));
    }

    public function saveCoreValues(Request $request, Section $section)
    {
        abort_unless(OfficialForms::isAdviser($request->user(), $section), 403);
        $data = $request->validate([
            'term' => ['required', 'integer', Rule::in($this->terms($section))],
            'ratings' => 'array',
            'ratings.*' => 'array',
            'ratings.*.*' => ['nullable', Rule::in(array_keys(CoreValues::RATINGS))],
        ]);
        $n = CoreValues::save($section, (int) $data['term'], $data['ratings'] ?? [], $request->user());

        return redirect()->route('forms.core-values', [$section, 'term' => $data['term']])->with('success', $n ? "Saved {$n} ratings." : 'No changes to save.');
    }

    public function measurements(Request $request, Section $section)
    {
        abort_unless(OfficialForms::isAdviser($request->user(), $section), 403);
        $checkpoint = array_key_exists((string) $request->query('checkpoint'), LearnerMeasurement::CHECKPOINTS) ? (string) $request->query('checkpoint') : 'baseline';
        $learners = DataCatalog::learners($section);
        $measured = Measurements::forCheckpoint($section, $checkpoint);

        return view('forms.measurements', compact('section', 'checkpoint', 'learners', 'measured'));
    }

    public function saveMeasurements(Request $request, Section $section)
    {
        abort_unless(OfficialForms::isAdviser($request->user(), $section), 403);
        $data = $request->validate([
            'checkpoint' => ['required', Rule::in(array_keys(LearnerMeasurement::CHECKPOINTS))],
            'measured_on' => 'required|date|before_or_equal:today',
            'rows' => 'array',
            'rows.*.weight' => 'nullable|required_with:rows.*.height|numeric|between:5,200',
            'rows.*.height' => 'nullable|required_with:rows.*.weight|numeric|between:50,250',
        ], [
            'rows.*.weight.between' => 'Weight is in kilograms (5 to 200).',
            'rows.*.height.between' => 'Height is in centimeters (50 to 250).',
            'rows.*.weight.required_with' => 'Enter both weight and height, or leave both blank.',
            'rows.*.height.required_with' => 'Enter both weight and height, or leave both blank.',
        ]);
        $n = Measurements::save($section, $data['checkpoint'], $data['measured_on'], $data['rows'] ?? [], $request->user());

        return redirect()->route('forms.measurements', [$section, 'checkpoint' => $data['checkpoint']])->with('success', $n ? "Saved {$n} learners." : 'No changes to save.');
    }
}
