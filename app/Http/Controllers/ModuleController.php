<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\School;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Section 1.2: optional modules. Off = gone from menus, search, dashboards and routes. Data is kept. */
class ModuleController extends Controller
{
    public function edit()
    {
        return view('admin.modules', [
            'modules' => School::MODULES,
            'on' => School::modules(),
            'type' => (string) (Setting::get('school_type') ?: 'private'),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'modules' => 'array',
            'modules.*' => [Rule::in(array_keys(School::MODULES))],
            'recommended' => 'nullable|in:private,public,tertiary',
        ]);
        $before = School::modules();
        $after = $data['recommended'] ?? null
            ? School::MODULE_DEFAULTS[$data['recommended']]
            : array_values($data['modules'] ?? []);
        Setting::put('modules', json_encode(array_values($after)));
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'modules_changed', 'auditable_type' => 'Setting', 'auditable_id' => 0,
            'description' => 'Modules changed', 'old_values' => ['modules' => $before], 'new_values' => ['modules' => $after], 'ip' => $request->ip(), 'created_at' => now()]);

        return redirect()->route('modules.edit')->with('ok', 'Modules saved. Turned-off modules are hidden; their records are kept.');
    }
}
