<?php

namespace App\Http\Controllers;

use App\Models\GradeLevel;
use App\Models\SessionTemplate;
use App\Services\ClassSchedules;
use Illuminate\Http\Request;

/** Settings → Class schedules per grade level (same partial as the setup wizard step). */
class ScheduleSettingsController extends Controller
{
    public function edit()
    {
        return view('admin.schedules', [
            'levels' => GradeLevel::orderBy('sort_order')->get(),
            'templates' => SessionTemplate::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request)
    {
        $d = $request->validate(ClassSchedules::rules());
        $n = ClassSchedules::save($d['template'] ?? [], $d['breaks'] ?? [], $d['break_mode'] ?? []);

        return redirect()->route('schedules.edit')->with('ok', "Class schedules saved for {$n} grade levels.");
    }

    /** JSON: create a schedule (New). */
    public function store(Request $request)
    {
        $t = ClassSchedules::saveTemplate(null, $request->validate(ClassSchedules::templateRules()));

        return response()->json(['ok' => __('schedule.saved'), 'id' => $t->id]);
    }

    /** JSON: change a schedule for every level that uses it, or (apply_to=level) only for one level via a copy. */
    public function updateTemplate(Request $request, SessionTemplate $template)
    {
        $d = $request->validate(ClassSchedules::templateRules() + ['apply_to' => 'nullable|in:all,level', 'level_id' => 'required_if:apply_to,level|nullable|integer|exists:grade_levels,id']);
        if (($d['apply_to'] ?? 'all') === 'level') {
            $t = ClassSchedules::saveForOneLevel($template, GradeLevel::findOrFail($d['level_id']), $d);
        } else {
            $t = ClassSchedules::saveTemplate($template, $d);
        }

        return response()->json(['ok' => __('schedule.saved'), 'id' => $t->id]);
    }

    public function duplicate(SessionTemplate $template)
    {
        $t = ClassSchedules::duplicate($template);

        return response()->json(['ok' => __('schedule.duplicated'), 'id' => $t->id]);
    }

    public function destroy(SessionTemplate $template)
    {
        if ($template->is_default || ClassSchedules::usedBy($template) > 0) {
            return response()->json(['message' => __('schedule.in_use')], 422);
        }
        $template->delete();

        return response()->json(['ok' => __('schedule.deleted')]);
    }
}
