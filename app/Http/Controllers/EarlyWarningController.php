<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\EarlyWarning;
use App\Support\Role;
use Illuminate\Http\Request;

/** Early warning list: advisers see their advisory students; guidance, principal and admin see everyone. */
class EarlyWarningController extends Controller
{
    public function index(Request $request, EarlyWarning $ew)
    {
        $user = $request->user();
        $all = $user->hasRole(Role::ADMIN, Role::PRINCIPAL, Role::GUIDANCE);
        $flags = $ew->flags($all ? null : $user);
        AuditLog::record('viewed', $user, [], ['page' => 'early-warnings', 'students' => $flags->count()]);

        return view('early-warning.index', [
            'flags' => $flags,
            't' => $ew->thresholds(),
            'frequency' => Setting::get('ew_frequency'),
            'email' => Setting::get('ew_email') === '1',
            'canEdit' => $user->hasRole(Role::ADMIN),
            'scope' => $all ? 'all' : 'advisory',
        ]);
    }

    public function settings(Request $request)
    {
        $data = $request->validate([
            'ew_frequency' => 'required|in:daily,weekly',
            'ew_window_days' => 'required|integer|min:3|max:90',
            'ew_absences' => 'required|integer|min:1|max:60',
            'ew_grade_drop' => 'required|integer|min:1|max:100',
            'ew_missing_work' => 'required|integer|min:1|max:50',
        ]);
        foreach ($data as $k => $v) {
            Setting::put($k, (string) $v);
        }
        Setting::put('ew_email', $request->boolean('ew_email') ? '1' : '0');

        return back()->with('ok', 'Early-warning settings saved.');
    }
}
