<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Retention;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Superadmin only: how long access-log rows and graduates' records are kept (RA 10173). */
class RetentionSettingsController extends Controller
{
    public function edit(Request $request)
    {
        abort_unless($request->user()?->isSuperadmin(), 403);

        return view('admin.retention', [
            'access' => Retention::setting('access_log_retention'),
            'graduates' => Retention::setting('graduate_retention'),
            'years' => (int) Retention::setting('graduate_retention_years'),
        ]);
    }

    public function update(Request $request)
    {
        abort_unless($request->user()?->isSuperadmin(), 403);
        $d = $request->validate([
            'access_log_retention' => ['required', Rule::in(Retention::ACCESS_CHOICES)],
            'graduate_retention' => ['required', Rule::in(Retention::GRADUATE_CHOICES)],
            'graduate_retention_years' => ['required', 'integer', Rule::in(Retention::YEAR_CHOICES)],
        ]);
        $old = [];
        foreach ($d as $k => $v) {
            $old[$k] = Retention::setting($k);
            Setting::put($k, (string) $v);
        }
        AuditLog::record('retention_settings', null, $old, $d, 'Changed data retention rules');

        return back()->with('ok', __('retention.saved'));
    }
}
