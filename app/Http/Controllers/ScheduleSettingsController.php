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
        $n = ClassSchedules::save($d['template'] ?? [], $d['breaks'] ?? []);

        return redirect()->route('schedules.edit')->with('ok', "Class schedules saved for {$n} grade levels.");
    }
}
